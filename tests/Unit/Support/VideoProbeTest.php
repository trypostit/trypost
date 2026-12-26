<?php

declare(strict_types=1);

use App\Support\VideoProbe;

function mp4Atom(string $type, string $payload, bool $largesize = false): string
{
    if ($largesize) {
        return pack('N', 1).$type.pack('J', 16 + strlen($payload)).$payload;
    }

    return pack('N', 8 + strlen($payload)).$type.$payload;
}

function mp4Mvhd(int $timescale, int $duration, int $version = 0): string
{
    if ($version === 1) {
        return mp4Atom('mvhd', "\x01\0\0\0".pack('J', 0).pack('J', 0).pack('N', $timescale).pack('J', $duration).str_repeat("\0", 80));
    }

    return mp4Atom('mvhd', "\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', $timescale).pack('N', $duration).str_repeat("\0", 80));
}

function mp4Tkhd(int $width, int $height, int $rotation = 0, int $version = 0): string
{
    [$a, $b, $c, $d] = match ($rotation) {
        0 => [1, 0, 0, 1],
        90 => [0, 1, -1, 0],
        180 => [-1, 0, 0, -1],
        270 => [0, -1, 1, 0],
    };

    $matrix = pack('N*', $a * 0x10000, $b * 0x10000, 0, $c * 0x10000, $d * 0x10000, 0, 0, 0, 0x40000000);

    return mp4Atom('tkhd', mp4TkhdHeader($version).str_repeat("\0", 16).$matrix.pack('N2', $width * 0x10000, $height * 0x10000));
}

function mp4TkhdHeader(int $version): string
{
    if ($version === 1) {
        return "\x01\0\0\x03".str_repeat("\0", 32);
    }

    return "\0\0\0\x03".str_repeat("\0", 20);
}

function mp4Trak(string $tkhd): string
{
    return mp4Atom('trak', $tkhd.mp4Atom('mdia', str_repeat('m', 16)));
}

function mp4File(string ...$atoms): string
{
    return implode('', $atoms);
}

function bytesReader(string $bytes): Closure
{
    return fn (int $offset, int $length): string => substr($bytes, $offset, $length);
}

/**
 * @param  list<array{int, int}>  $reads
 */
function recordingReader(string $bytes, array &$reads): Closure
{
    return function (int $offset, int $length) use ($bytes, &$reads): string {
        $reads[] = [$offset, $length];

        return substr($bytes, $offset, $length);
    };
}

/**
 * @return array{duration?: float, width?: int, height?: int}
 */
function probeBytes(string $bytes): array
{
    return VideoProbe::fromReader(bytesReader($bytes), strlen($bytes));
}

function mp4WithMoov(string ...$moovChildren): string
{
    return mp4File(mp4Atom('ftyp', 'isom'), mp4Atom('moov', implode('', $moovChildren)));
}

test('reads the duration and size of the real fixture whose moov follows mdat', function (): void {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample.mp4')))->toBe(['duration' => 1.0, 'width' => 64, 'height' => 64]);
});

test('reads real ffmpeg output: a QuickTime .mov and a version 1 mvhd', function (): void {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample.mov')))->toBe(['duration' => 2.5, 'width' => 16, 'height' => 16])
        ->and(VideoProbe::fromFile(base_path('tests/fixtures/sample-mvhd-v1.mp4')))->toBe(['duration' => 2_400_000.0, 'width' => 16, 'height' => 16]);
});

test('reads a real phone-style video stored landscape with a 90 degree display rotation as portrait', function (): void {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample-rotated.mp4')))->toBe(['duration' => 0.5, 'width' => 18, 'height' => 32]);
});

test('reads the displayed size of landscape, portrait and square videos', function (int $width, int $height): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Trak(mp4Tkhd($width, $height)))))
        ->toBe(['duration' => 12.0, 'width' => $width, 'height' => $height]);
})->with([
    'landscape 16:9' => [1920, 1080],
    'portrait 9:16' => [1080, 1920],
    'square' => [1080, 1080],
]);

test('swaps width and height when the track is rotated a quarter turn', function (int $rotation, array $size): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Trak(mp4Tkhd(1920, 1080, $rotation)))))
        ->toBe(['duration' => 12.0, ...$size]);
})->with([
    '90 degrees' => [90, ['width' => 1080, 'height' => 1920]],
    '180 degrees' => [180, ['width' => 1920, 'height' => 1080]],
    '270 degrees' => [270, ['width' => 1080, 'height' => 1920]],
]);

test('reads a version 1 tkhd', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Trak(mp4Tkhd(1080, 1920, version: 1)))))
        ->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920]);
});

test('skips an audio track in front of the video track', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Trak(mp4Tkhd(0, 0)), mp4Trak(mp4Tkhd(1080, 1920)))))
        ->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920]);
});

test('reads no size from an audio-only file, a trak without tkhd or a truncated tkhd', function (): void {
    $truncatedTkhd = mp4Atom('trak', mp4Atom('tkhd', "\0\0\0\x03".str_repeat("\0", 60)));

    expect(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Trak(mp4Tkhd(0, 0)))))->toBe(['duration' => 12.0])
        ->and(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), mp4Atom('trak', mp4Atom('mdia', 'x')))))->toBe(['duration' => 12.0])
        ->and(probeBytes(mp4WithMoov(mp4Mvhd(1, 12), $truncatedTkhd)))->toBe(['duration' => 12.0]);
});

test('reads the size even when the duration is unknown', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1000, 0xFFFFFFFF), mp4Trak(mp4Tkhd(1080, 1920)))))
        ->toBe(['width' => 1080, 'height' => 1920]);
});

test('treats the all-ones "unknown" duration as missing in both mvhd versions', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1000, 0xFFFFFFFF))))->toBe([])
        ->and(probeBytes(mp4WithMoov(mp4Mvhd(1000, -1, version: 1))))->toBe([]);
});

test('reads a moov-first file', function (): void {
    $bytes = mp4File(mp4Atom('ftyp', 'isom'), mp4Atom('moov', mp4Mvhd(600, 45_000)), mp4Atom('mdat', str_repeat('x', 100)));

    expect(probeBytes($bytes))->toBe(['duration' => 75.0]);
});

test('reads a version 1 mvhd with 64-bit duration', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1000, 7_215_000, version: 1))))->toBe(['duration' => 7215.0]);
});

test('rounds the duration to two decimals', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(1000, 1239))))->toBe(['duration' => 1.24]);
});

test('skips a largesize mdat and a trailing size-zero atom', function (): void {
    $bytes = mp4File(mp4Atom('ftyp', 'isom'), mp4Atom('mdat', str_repeat('x', 64), largesize: true), pack('N', 0).'moov'.mp4Mvhd(30, 90));

    expect(probeBytes($bytes))->toBe(['duration' => 3.0]);
});

test('reads nothing when there is no mvhd, the duration is zero, or the bytes are not a video', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Atom('udta', 'x'))))->toBe([])
        ->and(probeBytes(mp4WithMoov(mp4Mvhd(1000, 0))))->toBe([])
        ->and(probeBytes('not a video at all'))->toBe([])
        ->and(probeBytes(''))->toBe([]);
});

test('stops on a truncated or malformed atom header instead of looping', function (): void {
    $truncated = mp4Atom('ftyp', 'isom').pack('N', 5000).'moov';
    $zeroSized = mp4Atom('ftyp', 'isom').pack('N', 4).'moov'.mp4Mvhd(1, 1);

    expect(probeBytes($truncated))->toBe([])
        ->and(probeBytes($zeroSized))->toBe([]);
});

test('reads only atom headers and the boxes it needs, never the mdat payload', function (): void {
    $bytes = mp4File(
        mp4Atom('ftyp', 'isom'),
        mp4Atom('mdat', str_repeat('x', 1_000_000)),
        mp4Atom('moov', mp4Mvhd(1, 12).mp4Trak(mp4Tkhd(1080, 1920))),
    );
    $reads = [];

    $meta = VideoProbe::fromReader(recordingReader($bytes, $reads), strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920])
        ->and(collect($reads)->sum(1))->toBeLessThan(300);
});

test('takes the first mvhd and the first video track, and reads nothing after them', function (): void {
    $moov = mp4Atom('moov', mp4Mvhd(1, 12)
        .mp4Trak(mp4Tkhd(0, 0))
        .mp4Trak(mp4Tkhd(1080, 1920))
        .mp4Trak(mp4Tkhd(640, 480))
        .mp4Mvhd(1, 99));
    $bytes = mp4File(mp4Atom('ftyp', 'isom'), $moov);
    $lastVideoTrack = strrpos($bytes, 'trak') - 4;
    $reads = [];

    $meta = VideoProbe::fromReader(recordingReader($bytes, $reads), strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920])
        ->and(collect($reads)->max(0))->toBeLessThan($lastVideoTrack);
});

test('gives up after a bounded number of atoms so a padded upload cannot fan out into thousands of reads', function (): void {
    $padding = str_repeat(mp4Atom('free', ''), 10_000);
    $bytes = mp4File(mp4Atom('ftyp', 'isom'), $padding, mp4Atom('moov', mp4Mvhd(1, 12)));
    $reads = [];

    $meta = VideoProbe::fromReader(recordingReader($bytes, $reads), strlen($bytes));

    expect($meta)->toBe([])
        ->and(collect($reads)->count())->toBeLessThanOrEqual(64);
});

test('bounds the atoms walked inside moov too', function (): void {
    $padding = str_repeat(mp4Atom('free', ''), 10_000);
    $bytes = mp4WithMoov(mp4Mvhd(1, 12), $padding, mp4Trak(mp4Tkhd(1080, 1920)));
    $reads = [];

    $meta = VideoProbe::fromReader(recordingReader($bytes, $reads), strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0])
        ->and(collect($reads)->count())->toBeLessThanOrEqual(70);
});

test('reads nothing from an unreadable path', function (): void {
    expect(VideoProbe::fromFile('/nonexistent/clip.mp4'))->toBe([]);
});

test('returns the duration meta of a positive finite number of seconds only', function (): void {
    expect(VideoProbe::durationMeta(1.239))->toBe(['duration' => 1.24])
        ->and(VideoProbe::durationMeta(null))->toBe([])
        ->and(VideoProbe::durationMeta(0.0))->toBe([])
        ->and(VideoProbe::durationMeta(-3.0))->toBe([])
        ->and(VideoProbe::durationMeta(INF))->toBe([])
        ->and(VideoProbe::durationMeta(NAN))->toBe([]);
});

test('reads nothing for a zero timescale or an mvhd payload shorter than its version needs', function (): void {
    expect(probeBytes(mp4WithMoov(mp4Mvhd(0, 1000))))->toBe([])
        ->and(probeBytes(mp4WithMoov(mp4Atom('mvhd', "\x01".str_repeat("\0", 19)))))->toBe([])
        ->and(probeBytes(mp4WithMoov(mp4Atom('mvhd', str_repeat("\0", 8)))))->toBe([]);
});
