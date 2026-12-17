<?php

declare(strict_types=1);

use App\Enums\User\Locale;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

const YOUTUBE_NAME_KEYS_NOT_SHOWN_FOR_YOUTUBE = [
    'detail.labels.follows',
    'channel.metrics.follows_gained.label',
    'channel.metrics.follows_gained.about',
    'metrics.following',
    'metrics.organic_followers',
    'metrics.page_followers',
    'metrics.paid_followers',
];

/**
 * @return list<string>
 */
function youtubeNameKeys(): array
{
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('node is unavailable');
    }

    $process = (new Process([
        $node,
        base_path('tests/fixtures/youtube-name-keys-harness.ts'),
        resource_path('js/lib/app/youtubeNameKeys.ts'),
    ]))->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @return array<string, string>
 */
function youtubeNamesAnalyticsCopy(Locale $locale): array
{
    return Arr::dot(require lang_path("{$locale->value}/analytics.php"));
}

test('every analytics text about followers or reactions has a youtube version', function () {
    $english = Arr::except(youtubeNamesAnalyticsCopy(Locale::DEFAULT), YOUTUBE_NAME_KEYS_NOT_SHOWN_FOR_YOUTUBE);
    $aboutFollowersOrReactions = collect($english)
        ->reject(fn (mixed $text, string $key): bool => Str::startsWith($key, 'youtube.'))
        ->filter(fn (mixed $text): bool => is_string($text) && Str::isMatch('/follow|react/i', $text))
        ->keys()
        ->all();

    expect(youtubeNameKeys())->toEqualCanonicalizing($aboutFollowersOrReactions);
});

test('every youtube version exists in every locale and never says followers or reactions in english', function () {
    $keys = youtubeNameKeys();

    foreach (Locale::cases() as $locale) {
        $copy = youtubeNamesAnalyticsCopy($locale);

        $missing = array_values(array_filter($keys, fn (string $key): bool => ! array_key_exists("youtube.{$key}", $copy)));

        expect($missing)->toBe([], "{$locale->value} misses a youtube version");
    }

    $english = youtubeNamesAnalyticsCopy(Locale::DEFAULT);

    foreach ($keys as $key) {
        expect($english["youtube.{$key}"])->not->toMatch('/follow|react/i');
    }
});
