<?php

declare(strict_types=1);

use App\Services\Social\ContentSanitizer;
use App\Support\LinkTlds;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

test('the typescript link detector agrees with the php one on every corpus entry', function () {
    $corpusPath = base_path('tests/fixtures/x-link-corpus.json');
    $corpus = File::json($corpusPath, JSON_THROW_ON_ERROR);

    $tldsPath = parityTempPath('tlds');

    try {
        File::put($tldsPath, collect(LinkTlds::all())->toJson(JSON_THROW_ON_ERROR));

        $process = new Process([
            'node',
            base_path('tests/fixtures/x-link-detection-harness.ts'),
            $tldsPath,
            resource_path('js'),
            $corpusPath,
        ]);
        $process->run();
    } finally {
        File::delete($tldsPath);
    }

    if (! $process->isSuccessful()) {
        $this->markTestSkipped('node is unavailable: '.$process->getErrorOutput());
    }

    $sanitizer = new ContentSanitizer;

    $fromPhp = Arr::map($corpus, fn (string $entry): bool => $sanitizer->containsXLink($entry));
    $fromTypeScript = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect(collect($corpus)->combine($fromTypeScript)->all())->toEqual(collect($corpus)->combine($fromPhp)->all());
});
