<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Generator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Reads a video's duration (`moov > mvhd`) and displayed size (`moov > trak >
 * tkhd`) from an MP4 / MOV file. Only atom headers and those two boxes are
 * read, so a file whose `moov` sits after a large `mdat` costs a handful of
 * small reads rather than a full download.
 */
final class VideoProbe
{
    private const ATOM_HEADER_BYTES = 8;

    private const ATOM_LARGE_HEADER_BYTES = 16;

    private const MVHD_V0_BYTES = 20;

    private const MVHD_V1_BYTES = 32;

    private const MVHD_UNKNOWN_DURATION = 0xFFFFFFFF;

    private const TKHD_V0_MATRIX_OFFSET = 40;

    private const TKHD_V1_MATRIX_OFFSET = 52;

    private const TKHD_MATRIX_AND_SIZE_BYTES = 44;

    /**
     * A real file has a handful of atoms per level (`ftyp`, `moov`, `mdat`, a
     * few `trak`s). Each header is one read — a ranged GET on object storage —
     * so an upload padded with thousands of tiny atoms must not turn into
     * thousands of requests. Past this many, the duration and size are simply unknown.
     */
    private const MAX_ATOMS_PER_LEVEL = 64;

    /**
     * @param  Closure(int, int): string  $reader  Returns up to `$length` bytes starting at `$offset`.
     */
    private function __construct(
        private readonly Closure $reader,
        private readonly int $fileSize,
    ) {}

    /**
     * @return array{duration?: float, width?: int, height?: int}
     */
    public static function fromFile(string $path): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        try {
            return self::fromReader(
                static fn (int $offset, int $length): string => self::readFromHandle($handle, $offset, $length),
                (int) data_get(fstat($handle), 'size', 0),
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private static function readFromHandle($handle, int $offset, int $length): string
    {
        if (fseek($handle, $offset) !== 0) {
            return '';
        }

        return (string) fread($handle, $length);
    }

    /**
     * @param  Closure(int, int): string  $reader  Returns up to `$length` bytes starting at `$offset`.
     * @return array{duration?: float, width?: int, height?: int}
     */
    public static function fromReader(Closure $reader, int $fileSize): array
    {
        return (new self($reader, max(0, $fileSize)))->probe();
    }

    /**
     * INF cannot be JSON-encoded, so a non-finite duration is left out like a missing one.
     *
     * @return array{duration?: float}
     */
    public static function durationMeta(?float $seconds): array
    {
        if (blank($seconds) || ! is_finite($seconds) || $seconds <= 0) {
            return [];
        }

        return ['duration' => round($seconds, 2)];
    }

    /**
     * One walk over `moov`: the first `mvhd`, and the first `trak` whose `tkhd`
     * has a size (an audio track's is 0x0). It stops once it has both.
     *
     * @return array{duration?: float, width?: int, height?: int}
     */
    private function probe(): array
    {
        $moovBounds = $this->findChildAtom('moov', [0, $this->fileSize]);

        if (blank($moovBounds)) {
            return [];
        }

        $mvhdBounds = null;
        $displaySize = [];

        foreach ($this->childAtoms(...$moovBounds) as $type => $bounds) {
            if ($type === 'mvhd') {
                $mvhdBounds ??= $bounds;
            }

            if ($type === 'trak' && blank($displaySize)) {
                $displaySize = $this->displaySize($this->findChildAtom('tkhd', $bounds));
            }

            if (filled($mvhdBounds) && filled($displaySize)) {
                break;
            }
        }

        return [...self::durationMeta($this->durationInSeconds($mvhdBounds)), ...$displaySize];
    }

    /**
     * Payload bounds of the first `$type` atom laid out within `$parentBounds`.
     *
     * @param  array{int, int}|null  $parentBounds
     * @return array{int, int}|null
     */
    private function findChildAtom(string $type, ?array $parentBounds): ?array
    {
        if (blank($parentBounds)) {
            return null;
        }

        return Arr::first(
            $this->childAtoms(...$parentBounds),
            fn (array $bounds, string $atomType): bool => $atomType === $type,
        );
    }

    /**
     * Walks the atoms laid out between `$from` and `$to`, yielding each type
     * with its payload bounds. A header that cannot be read, or one atom too
     * many, ends the walk.
     *
     * @return Generator<string, array{int, int}>
     */
    private function childAtoms(int $from, int $to): Generator
    {
        $offset = $from;
        $atomsLeft = self::MAX_ATOMS_PER_LEVEL;

        while ($atomsLeft-- > 0 && $offset + self::ATOM_HEADER_BYTES <= $to && ($header = $this->readAtomHeader($offset, $to)) !== null) {
            [$atomSize, $type, $headerSize] = $header;

            yield $type => [$offset + $headerSize, $offset + $atomSize];

            $offset += $atomSize;
        }
    }

    /**
     * Reads one atom header. A size of 1 means a 64-bit "largesize" follows the
     * type; a size of 0 means the atom runs to the end of its parent. Either way
     * the size is clamped to the bytes that remain.
     *
     * @return array{int, string, int}|null
     */
    private function readAtomHeader(int $offset, int $to): ?array
    {
        $bytesLeft = $to - $offset;
        $header = $this->read($offset, min(self::ATOM_LARGE_HEADER_BYTES, $bytesLeft));

        if (strlen($header) < self::ATOM_HEADER_BYTES) {
            return null;
        }

        ['size' => $atomSize, 'type' => $type] = unpack('Nsize/a4type', $header);
        $headerSize = self::ATOM_HEADER_BYTES;

        if ($atomSize === 1 && strlen($header) === self::ATOM_LARGE_HEADER_BYTES) {
            [1 => $atomSize] = unpack('J', $header, self::ATOM_HEADER_BYTES);
            $headerSize = self::ATOM_LARGE_HEADER_BYTES;
        } elseif ($atomSize === 0) {
            $atomSize = $bytesLeft;
        }

        $atomSize = min($atomSize, $bytesLeft);

        return $atomSize < $headerSize ? null : [$atomSize, $type, $headerSize];
    }

    /**
     * Wide times (version 1) push `timescale` and `duration` from offsets
     * 12 / 16 to 20 / 24 and make `duration` 64-bit as well.
     *
     * A duration of all 1s means "unknown" per ISO 14496-12. In version 1 that
     * reads back as -1 and fails the `> 0` check on its own; version 0 needs
     * the explicit sentinel, or a live capture would report ~49 days.
     *
     * @param  array{int, int}|null  $mvhdBounds
     */
    private function durationInSeconds(?array $mvhdBounds): ?float
    {
        if (blank($mvhdBounds)) {
            return null;
        }

        [$start, $end] = $mvhdBounds;

        if ($end - $start < self::MVHD_V0_BYTES) {
            return null;
        }

        $mvhd = $this->read($start, min($end - $start, self::MVHD_V1_BYTES));
        $hasWideTimes = $this->hasWideTimes($mvhd);
        $bytesNeeded = $hasWideTimes ? self::MVHD_V1_BYTES : self::MVHD_V0_BYTES;
        $layout = $hasWideTimes ? 'x20/Ntimescale/Jduration' : 'x12/Ntimescale/Nduration';

        if (strlen($mvhd) < $bytesNeeded) {
            return null;
        }

        ['timescale' => $timescale, 'duration' => $duration] = unpack($layout, $mvhd);

        if ($timescale <= 0 || $duration <= 0 || $duration === self::MVHD_UNKNOWN_DURATION) {
            return null;
        }

        return $duration / $timescale;
    }

    /**
     * `tkhd` holds the track's display size as 16.16 fixed point after its
     * transformation matrix; wide times (version 1) move the matrix from
     * offset 40 to 52. A phone stores a portrait video landscape with a quarter
     * turn in the matrix (a = d = 0), so the displayed size is the stored one swapped.
     *
     * @param  array{int, int}|null  $tkhdBounds
     * @return array{width?: int, height?: int}
     */
    private function displaySize(?array $tkhdBounds): array
    {
        if (blank($tkhdBounds)) {
            return [];
        }

        [$start, $end] = $tkhdBounds;
        $tkhd = $this->read($start, min($end - $start, self::TKHD_V1_MATRIX_OFFSET + self::TKHD_MATRIX_AND_SIZE_BYTES));
        $matrixOffset = $this->hasWideTimes($tkhd) ? self::TKHD_V1_MATRIX_OFFSET : self::TKHD_V0_MATRIX_OFFSET;

        if (strlen($tkhd) < $matrixOffset + self::TKHD_MATRIX_AND_SIZE_BYTES) {
            return [];
        }

        ['a' => $matrixA, 'd' => $matrixD, 'width' => $width, 'height' => $height] = unpack('Na/x12/Nd/x16/Nwidth/Nheight', $tkhd, $matrixOffset);
        $width >>= 16;
        $height >>= 16;

        if ($width === 0 || $height === 0) {
            return [];
        }

        if ($matrixA === 0 && $matrixD === 0) {
            return ['width' => $height, 'height' => $width];
        }

        return ['width' => $width, 'height' => $height];
    }

    /**
     * Version 1 of `mvhd` and `tkhd` stores the creation and modification times
     * as 64-bit values, which pushes every field after them further in.
     */
    private function hasWideTimes(string $box): bool
    {
        return Str::startsWith($box, "\x01");
    }

    private function read(int $offset, int $length): string
    {
        return ($this->reader)($offset, $length);
    }
}
