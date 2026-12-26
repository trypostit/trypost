<?php

declare(strict_types=1);

use App\Enums\User\Locale;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

const YOUTUBE_NAME_KEYS_NOT_SHOWN_FOR_YOUTUBE = [
    'analytics.detail.labels.follows',
    'analytics.channel.metrics.follows_gained.label',
    'analytics.channel.metrics.follows_gained.about',
    'analytics.metrics.following',
    'analytics.metrics.organic_followers',
    'analytics.metrics.page_followers',
    'analytics.metrics.paid_followers',
];

/**
 * @return array<string, string>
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
    return Arr::dot(['analytics' => require lang_path("{$locale->value}/analytics.php")]);
}

test('every analytics text about followers or reactions has a youtube version', function (): void {
    $english = Arr::except(youtubeNamesAnalyticsCopy(Locale::DEFAULT), YOUTUBE_NAME_KEYS_NOT_SHOWN_FOR_YOUTUBE);
    $aboutFollowersOrReactions = collect($english)
        ->reject(fn (mixed $text, string $key): bool => Str::startsWith($key, 'analytics.youtube.'))
        ->filter(fn (mixed $text): bool => is_string($text) && Str::isMatch('/follow|react/i', $text))
        ->keys()
        ->all();

    expect(array_keys(youtubeNameKeys()))->toEqualCanonicalizing($aboutFollowersOrReactions);
});

test('every youtube version exists in every locale and never says followers or reactions in english', function (): void {
    $youtubeKeys = array_values(youtubeNameKeys());

    foreach (Locale::cases() as $locale) {
        $missing = Arr::except(array_flip($youtubeKeys), array_keys(youtubeNamesAnalyticsCopy($locale)));

        expect(array_keys($missing))->toBe([], "{$locale->value} misses a youtube version");
    }

    $english = youtubeNamesAnalyticsCopy(Locale::DEFAULT);

    foreach ($youtubeKeys as $youtubeKey) {
        expect($youtubeKey)->toStartWith('analytics.youtube.')
            ->and($english[$youtubeKey])->not->toMatch('/follow|react/i');
    }
});
