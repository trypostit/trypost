<?php

declare(strict_types=1);

use App\Services\Social\ContentSanitizer;
use App\Support\LinkTlds;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

test('the typescript link detector agrees with the php one on every corpus entry', function (): void {
    $corpus = File::json(base_path('tests/fixtures/x-link-corpus.json'), JSON_THROW_ON_ERROR);

    $sanitizer = new ContentSanitizer;

    $fromPhp = Arr::map($corpus, fn (string $entry): bool => $sanitizer->containsXLink($entry));
    $fromTypeScript = callTypeScript('lib/app/xLinks', 'containsXLink', Arr::map($corpus, fn (string $entry): array => [$entry, LinkTlds::all()]));

    expect(collect($corpus)->combine($fromTypeScript)->all())->toEqual(collect($corpus)->combine($fromPhp)->all());
});
