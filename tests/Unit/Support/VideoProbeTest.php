<?php

declare(strict_types=1);

use App\Support\VideoProbe;

function probeAtom(string $type, string $payload, bool $largesize = false): string
{
    if ($largesize) {
        return pack('N', 1).$type.pack('J', 16 + strlen($payload)).$payload;
    }

    return pack('N', 8 + strlen($payload)).$type.$payload;
}

function probeMvhd(int $timescale, int $duration, int $version = 0): string
{
    if ($version === 1) {
        return probeAtom('mvhd', "\x01\0\0\0".pack('J', 0).pack('J', 0).pack('N', $timescale).pack('J', $duration).str_repeat("\0", 80));
    }

    return probeAtom('mvhd', "\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', $timescale).pack('N', $duration).str_repeat("\0", 80));
}

function probeTkhd(int $width, int $height, int $rotation = 0, int $version = 0): string
{
    [$a, $b, $c, $d] = match ($rotation) {
        0 => [1, 0, 0, 1],
        90 => [0, 1, -1, 0],
        180 => [-1, 0, 0, -1],
        270 => [0, -1, 1, 0],
    };

    $header = "\0\0\0\x03".str_repeat("\0", 20);

    if ($version === 1) {
        $header = "\x01\0\0\x03".str_repeat("\0", 32);
    }

    $matrix = pack('N*', $a * 0x10000, $b * 0x10000, 0, $c * 0x10000, $d * 0x10000, 0, 0, 0, 0x40000000);

    return probeAtom('tkhd', $header.str_repeat("\0", 16).$matrix.pack('N2', $width * 0x10000, $height * 0x10000));
}

function probeTrak(string $tkhd): string
{
    return probeAtom('trak', $tkhd.probeAtom('mdia', str_repeat('m', 16)));
}

function probeMp4(string ...$atoms): string
{
    return implode('', $atoms);
}

function probeReader(string $bytes): Closure
{
    return fn (int $offset, int $length): string => substr($bytes, $offset, $length);
}

/**
 * @return array{duration?: float, width?: int, height?: int}
 */
function probeBytes(string $bytes): array
{
    return VideoProbe::fromReader(probeReader($bytes), strlen($bytes));
}

function probeVideo(string ...$moovChildren): string
{
    return probeMp4(probeAtom('ftyp', 'isom'), probeAtom('moov', implode('', $moovChildren)));
}

test('reads the duration and size of the real fixture whose moov follows mdat', function () {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample.mp4')))->toBe(['duration' => 1.0, 'width' => 64, 'height' => 64]);
});

test('reads real ffmpeg output: a QuickTime .mov and a version 1 mvhd', function () {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample.mov')))->toBe(['duration' => 2.5, 'width' => 16, 'height' => 16])
        ->and(VideoProbe::fromFile(base_path('tests/fixtures/sample-mvhd-v1.mp4')))->toBe(['duration' => 2_400_000.0, 'width' => 16, 'height' => 16]);
});

test('reads a real phone-style video stored landscape with a 90 degree display rotation as portrait', function () {
    expect(VideoProbe::fromFile(base_path('tests/fixtures/sample-rotated.mp4')))->toBe(['duration' => 0.5, 'width' => 18, 'height' => 32]);
});

test('reads the displayed size of landscape, portrait and square videos', function (int $width, int $height) {
    expect(probeBytes(probeVideo(probeMvhd(1, 12), probeTrak(probeTkhd($width, $height)))))
        ->toBe(['duration' => 12.0, 'width' => $width, 'height' => $height]);
})->with([
    'landscape 16:9' => [1920, 1080],
    'portrait 9:16' => [1080, 1920],
    'square' => [1080, 1080],
]);

test('swaps width and height when the track is rotated a quarter turn', function (int $rotation, array $size) {
    expect(probeBytes(probeVideo(probeMvhd(1, 12), probeTrak(probeTkhd(1920, 1080, $rotation)))))
        ->toBe(['duration' => 12.0, ...$size]);
})->with([
    '90 degrees' => [90, ['width' => 1080, 'height' => 1920]],
    '180 degrees' => [180, ['width' => 1920, 'height' => 1080]],
    '270 degrees' => [270, ['width' => 1080, 'height' => 1920]],
]);

test('reads a version 1 tkhd', function () {
    expect(probeBytes(probeVideo(probeMvhd(1, 12), probeTrak(probeTkhd(1080, 1920, version: 1)))))
        ->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920]);
});

test('skips an audio track in front of the video track', function () {
    expect(probeBytes(probeVideo(probeMvhd(1, 12), probeTrak(probeTkhd(0, 0)), probeTrak(probeTkhd(1080, 1920)))))
        ->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920]);
});

test('reads no size from an audio-only file, a trak without tkhd or a truncated tkhd', function () {
    $truncatedTkhd = probeAtom('trak', probeAtom('tkhd', "\0\0\0\x03".str_repeat("\0", 60)));

    expect(probeBytes(probeVideo(probeMvhd(1, 12), probeTrak(probeTkhd(0, 0)))))->toBe(['duration' => 12.0])
        ->and(probeBytes(probeVideo(probeMvhd(1, 12), probeAtom('trak', probeAtom('mdia', 'x')))))->toBe(['duration' => 12.0])
        ->and(probeBytes(probeVideo(probeMvhd(1, 12), $truncatedTkhd)))->toBe(['duration' => 12.0]);
});

test('reads the size even when the duration is unknown', function () {
    expect(probeBytes(probeVideo(probeMvhd(1000, 0xFFFFFFFF), probeTrak(probeTkhd(1080, 1920)))))
        ->toBe(['width' => 1080, 'height' => 1920]);
});

test('treats the all-ones "unknown" duration as missing in both mvhd versions', function () {
    expect(probeBytes(probeVideo(probeMvhd(1000, 0xFFFFFFFF))))->toBe([])
        ->and(probeBytes(probeVideo(probeMvhd(1000, -1, version: 1))))->toBe([]);
});

test('reads a moov-first file', function () {
    $bytes = probeMp4(probeAtom('ftyp', 'isom'), probeAtom('moov', probeMvhd(600, 45_000)), probeAtom('mdat', str_repeat('x', 100)));

    expect(probeBytes($bytes))->toBe(['duration' => 75.0]);
});

test('reads a version 1 mvhd with 64-bit duration', function () {
    expect(probeBytes(probeVideo(probeMvhd(1000, 7_215_000, version: 1))))->toBe(['duration' => 7215.0]);
});

test('rounds the duration to two decimals', function () {
    expect(probeBytes(probeVideo(probeMvhd(1000, 1239))))->toBe(['duration' => 1.24]);
});

test('skips a largesize mdat and a trailing size-zero atom', function () {
    $bytes = probeMp4(probeAtom('ftyp', 'isom'), probeAtom('mdat', str_repeat('x', 64), largesize: true), pack('N', 0).'moov'.probeMvhd(30, 90));

    expect(probeBytes($bytes))->toBe(['duration' => 3.0]);
});

test('reads nothing when there is no mvhd, the duration is zero, or the bytes are not a video', function () {
    expect(probeBytes(probeVideo(probeAtom('udta', 'x'))))->toBe([])
        ->and(probeBytes(probeVideo(probeMvhd(1000, 0))))->toBe([])
        ->and(probeBytes('not a video at all'))->toBe([])
        ->and(probeBytes(''))->toBe([]);
});

test('stops on a truncated or malformed atom header instead of looping', function () {
    $truncated = probeAtom('ftyp', 'isom').pack('N', 5000).'moov';
    $zeroSized = probeAtom('ftyp', 'isom').pack('N', 4).'moov'.probeMvhd(1, 1);

    expect(probeBytes($truncated))->toBe([])
        ->and(probeBytes($zeroSized))->toBe([]);
});

test('reads only atom headers and the boxes it needs, never the mdat payload', function () {
    $bytes = probeMp4(
        probeAtom('ftyp', 'isom'),
        probeAtom('mdat', str_repeat('x', 1_000_000)),
        probeAtom('moov', probeMvhd(1, 12).probeTrak(probeTkhd(1080, 1920))),
    );
    $bytesRead = 0;

    $meta = VideoProbe::fromReader(function (int $offset, int $length) use ($bytes, &$bytesRead): string {
        $bytesRead += $length;

        return substr($bytes, $offset, $length);
    }, strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920])
        ->and($bytesRead)->toBeLessThan(300);
});

test('takes the first mvhd and the first video track, and reads nothing after them', function () {
    $moov = probeAtom('moov', probeMvhd(1, 12)
        .probeTrak(probeTkhd(0, 0))
        .probeTrak(probeTkhd(1080, 1920))
        .probeTrak(probeTkhd(640, 480))
        .probeMvhd(1, 99));
    $bytes = probeMp4(probeAtom('ftyp', 'isom'), $moov);
    $lastVideoTrack = strrpos($bytes, 'trak') - 4;
    $offsets = [];

    $meta = VideoProbe::fromReader(function (int $offset, int $length) use ($bytes, &$offsets): string {
        $offsets[] = $offset;

        return substr($bytes, $offset, $length);
    }, strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0, 'width' => 1080, 'height' => 1920])
        ->and(max($offsets))->toBeLessThan($lastVideoTrack);
});

test('gives up after a bounded number of atoms so a padded upload cannot fan out into thousands of reads', function () {
    $padding = str_repeat(probeAtom('free', ''), 10_000);
    $bytes = probeMp4(probeAtom('ftyp', 'isom'), $padding, probeAtom('moov', probeMvhd(1, 12)));
    $reads = 0;

    $meta = VideoProbe::fromReader(function (int $offset, int $length) use ($bytes, &$reads): string {
        $reads++;

        return substr($bytes, $offset, $length);
    }, strlen($bytes));

    expect($meta)->toBe([])
        ->and($reads)->toBeLessThanOrEqual(64);
});

test('bounds the atoms walked inside moov too', function () {
    $padding = str_repeat(probeAtom('free', ''), 10_000);
    $bytes = probeVideo(probeMvhd(1, 12), $padding, probeTrak(probeTkhd(1080, 1920)));
    $reads = 0;

    $meta = VideoProbe::fromReader(function (int $offset, int $length) use ($bytes, &$reads): string {
        $reads++;

        return substr($bytes, $offset, $length);
    }, strlen($bytes));

    expect($meta)->toBe(['duration' => 12.0])
        ->and($reads)->toBeLessThanOrEqual(70);
});

test('reads nothing from an unreadable path', function () {
    expect(VideoProbe::fromFile('/nonexistent/clip.mp4'))->toBe([]);
});

test('returns the duration meta of a positive finite number of seconds only', function () {
    expect(VideoProbe::durationMeta(1.239))->toBe(['duration' => 1.24])
        ->and(VideoProbe::durationMeta(null))->toBe([])
        ->and(VideoProbe::durationMeta(0.0))->toBe([])
        ->and(VideoProbe::durationMeta(-3.0))->toBe([])
        ->and(VideoProbe::durationMeta(INF))->toBe([])
        ->and(VideoProbe::durationMeta(NAN))->toBe([]);
});

test('reads nothing for a zero timescale or an mvhd payload shorter than its version needs', function () {
    expect(probeBytes(probeVideo(probeMvhd(0, 1000))))->toBe([])
        ->and(probeBytes(probeVideo(probeAtom('mvhd', "\x01".str_repeat("\0", 19)))))->toBe([])
        ->and(probeBytes(probeVideo(probeAtom('mvhd', str_repeat("\0", 8)))))->toBe([]);
});
