<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\Media\Type as MediaType;
use App\Enums\PostPlatform\ContentType;
use App\Models\Media;
use App\Models\Workspace;
use App\Rules\ContentTypeCompatibleWithMedia;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * @return list<array{0: ContentType, 1: MediaType, 2: int, 3: int}>
 */
function aspectRatioParityCases(): array
{
    return [
        [ContentType::InstagramFeed, MediaType::Image, 1200, 628],
        [ContentType::InstagramFeed, MediaType::Image, 1910, 1000],
        [ContentType::InstagramFeed, MediaType::Image, 1080, 1350],
        [ContentType::InstagramFeed, MediaType::Image, 1080, 1440],
        [ContentType::InstagramFeed, MediaType::Image, 1080, 1449],
        [ContentType::InstagramFeed, MediaType::Image, 2200, 1000],
        [ContentType::InstagramFeed, MediaType::Image, 1920, 1005],
        [ContentType::InstagramFeed, MediaType::Image, 1920, 1006],
        [ContentType::YouTubeShort, MediaType::Video, 1080, 1080],
        [ContentType::YouTubeShort, MediaType::Video, 1081, 1080],
        [ContentType::YouTubeShort, MediaType::Video, 1100, 1000],
        [ContentType::YouTubeShort, MediaType::Video, 1920, 1080],
        [ContentType::FacebookReel, MediaType::Video, 600, 1000],
        [ContentType::FacebookReel, MediaType::Video, 1000, 2000],
        [ContentType::FacebookReel, MediaType::Video, 720, 1199],
        [ContentType::FacebookReel, MediaType::Video, 1000, 2010],
        [ContentType::FacebookReel, MediaType::Video, 570, 1000],
        [ContentType::ThreadsPost, MediaType::Image, 1100, 100],
    ];
}

/**
 * @param  list<array{width: int, height: int, min: float, max: float}>  $cases
 * @return list<array<string, string>|null>
 */
function runAspectRatioHarness(array $cases): array
{
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('node is unavailable');
    }

    $input = tempnam(sys_get_temp_dir(), 'aspect-ratio');
    file_put_contents($input, json_encode($cases, JSON_THROW_ON_ERROR));

    try {
        $process = (new Process([
            $node,
            base_path('tests/fixtures/aspect-ratio-harness.ts'),
            resource_path('js'),
            $input,
        ]))->mustRun();
    } finally {
        unlink($input);
    }

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('the composer checks and words an aspect ratio exactly like the server', function (): void {
    $cases = aspectRatioParityCases();

    $warnings = runAspectRatioHarness(array_map(function (array $case): array {
        [$contentType, $type, $width, $height] = $case;

        return ['width' => $width, 'height' => $height, ...$contentType->aspectRatioBounds($type)];
    }, $cases));

    $workspace = Workspace::factory()->create();

    foreach ($cases as $index => [$contentType, $type, $width, $height]) {
        $factory = Media::factory()->temporaryUpload($workspace);

        if ($type === MediaType::Video) {
            $factory = $factory->video();
        }

        $media = $factory->create(['meta' => ['width' => $width, 'height' => $height, 'duration' => 10]]);
        $serverMessage = data_get(ContentTypeCompatibleWithMedia::errorsFor(
            [['key' => 'media', 'content_type' => $contentType->value]],
            [MediaItem::fromMedia($media)->toArray()],
            $workspace,
        ), 'media');
        $composerWarning = $warnings[$index];
        $composerMessage = transform($composerWarning, fn (array $warning): string => trans(
            "posts.form.warnings.{$warning['key']}",
            ['destination' => $contentType->destinationLabel(), ...$warning],
        ));

        expect($composerMessage)->toBe($serverMessage, "{$contentType->value} {$width}x{$height}");
    }
});
