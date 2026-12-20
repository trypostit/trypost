<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Generator;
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
        private readonly int $size,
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
                static fn (int $offset, int $length): string => fseek($handle, $offset) === 0
                    ? (string) fread($handle, $length)
                    : '',
                (int) data_get(fstat($handle), 'size', 0),
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  Closure(int, int): string  $read  Returns up to `$length` bytes starting at `$offset`.
     * @return array{duration?: float, width?: int, height?: int}
     */
    public static function fromReader(Closure $read, int $totalSize): array
    {
        return (new self($read, max(0, $totalSize)))->meta();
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
    private function meta(): array
    {
        $moov = $this->payload('moov', [0, $this->size]);

        if ($moov === null) {
            return [];
        }

        $mvhd = null;
        $dimensions = [];

        foreach ($this->atoms(...$moov) as $type => $bounds) {
            if ($type === 'mvhd') {
                $mvhd ??= $bounds;
            }

            if ($type === 'trak' && blank($dimensions)) {
                $dimensions = $this->dimensions($this->payload('tkhd', $bounds));
            }

            if (filled($mvhd) && filled($dimensions)) {
                break;
            }
        }

        return [...self::durationMeta($this->seconds($mvhd)), ...$dimensions];
    }

    /**
     * Payload bounds of the first `$type` atom laid out within `$within`.
     *
     * @param  array{int, int}|null  $within
     * @return array{int, int}|null
     */
    private function payload(string $type, ?array $within): ?array
    {
        if ($within === null) {
            return null;
        }

        // A plain loop, not Arr::first(): that would drain the generator first,
        // reading every sibling header (one ranged GET each on object storage).
        foreach ($this->atoms(...$within) as $atomType => $bounds) {
            if ($atomType === $type) {
                return $bounds;
            }
        }

        return null;
    }

    /**
     * Walks the atoms laid out between `$from` and `$to`, yielding each type
     * with its payload bounds. A header that cannot be read, or one atom too
     * many, ends the walk.
     *
     * @return Generator<string, array{int, int}>
     */
    private function atoms(int $from, int $to): Generator
    {
        $offset = $from;
        $remaining = self::MAX_ATOMS_PER_LEVEL;

        while ($remaining-- > 0 && $offset + self::ATOM_HEADER_BYTES <= $to && ($header = $this->header($offset, $to)) !== null) {
            [$size, $type, $headerBytes] = $header;

            yield $type => [$offset + $headerBytes, $offset + $size];

            $offset += $size;
        }
    }

    /**
     * Reads one atom header. A size of 1 means a 64-bit "largesize" follows the
     * type; a size of 0 means the atom runs to the end of its parent. Either way
     * the size is clamped to the bytes that remain.
     *
     * @return array{int, string, int}|null
     */
    private function header(int $offset, int $to): ?array
    {
        $available = $to - $offset;
        $bytes = $this->read($offset, min(self::ATOM_LARGE_HEADER_BYTES, $available));

        if (strlen($bytes) < self::ATOM_HEADER_BYTES) {
            return null;
        }

        ['size' => $size, 'type' => $type] = unpack('Nsize/a4type', $bytes);
        $headerBytes = self::ATOM_HEADER_BYTES;

        if ($size === 1 && strlen($bytes) === self::ATOM_LARGE_HEADER_BYTES) {
            [1 => $size] = unpack('J', $bytes, self::ATOM_HEADER_BYTES);
            $headerBytes = self::ATOM_LARGE_HEADER_BYTES;
        } elseif ($size === 0) {
            $size = $available;
        }

        $size = min($size, $available);

        return $size < $headerBytes ? null : [$size, $type, $headerBytes];
    }

    /**
     * `mvhd` starts with a version byte; version 1 widens the creation and
     * modification times to 64 bits, which pushes `timescale` and `duration`
     * from offsets 12 / 16 to 20 / 24 and makes `duration` 64-bit as well.
     *
     * A duration of all 1s means "unknown" per ISO 14496-12. In version 1 that
     * reads back as -1 and fails the `> 0` check on its own; version 0 needs
     * the explicit sentinel, or a live capture would report ~49 days.
     *
     * @param  array{int, int}|null  $bounds
     */
    private function seconds(?array $bounds): ?float
    {
        if ($bounds === null) {
            return null;
        }

        [$start, $end] = $bounds;

        if ($end - $start < self::MVHD_V0_BYTES) {
            return null;
        }

        $mvhd = $this->read($start, min($end - $start, self::MVHD_V1_BYTES));

        $isVersion1 = Str::startsWith($mvhd, "\x01");
        $needed = $isVersion1 ? self::MVHD_V1_BYTES : self::MVHD_V0_BYTES;
        $format = $isVersion1 ? 'x20/Ntimescale/Jduration' : 'x12/Ntimescale/Nduration';

        if (strlen($mvhd) < $needed) {
            return null;
        }

        ['timescale' => $timescale, 'duration' => $duration] = unpack($format, $mvhd);

        return $timescale > 0 && $duration > 0 && $duration !== self::MVHD_UNKNOWN_DURATION
            ? $duration / $timescale
            : null;
    }

    /**
     * `tkhd` holds the track's display size as 16.16 fixed point after its
     * transformation matrix; version 1 widens its times, moving the matrix from
     * offset 40 to 52. A phone stores a portrait video landscape with a quarter
     * turn in the matrix (a = d = 0), so the displayed size is the stored one swapped.
     *
     * @param  array{int, int}|null  $bounds
     * @return array{width?: int, height?: int}
     */
    private function dimensions(?array $bounds): array
    {
        if ($bounds === null) {
            return [];
        }

        [$start, $end] = $bounds;
        $tkhd = $this->read($start, min($end - $start, self::TKHD_V1_MATRIX_OFFSET + self::TKHD_MATRIX_AND_SIZE_BYTES));
        $matrixOffset = Str::startsWith($tkhd, "\x01") ? self::TKHD_V1_MATRIX_OFFSET : self::TKHD_V0_MATRIX_OFFSET;

        if (strlen($tkhd) < $matrixOffset + self::TKHD_MATRIX_AND_SIZE_BYTES) {
            return [];
        }

        ['a' => $a, 'd' => $d, 'width' => $width, 'height' => $height] = unpack('Na/x12/Nd/x16/Nwidth/Nheight', $tkhd, $matrixOffset);
        $width >>= 16;
        $height >>= 16;

        if ($width === 0 || $height === 0) {
            return [];
        }

        if ($a === 0 && $d === 0) {
            return ['width' => $height, 'height' => $width];
        }

        return ['width' => $width, 'height' => $height];
    }

    private function read(int $offset, int $length): string
    {
        return ($this->reader)($offset, $length);
    }
}
