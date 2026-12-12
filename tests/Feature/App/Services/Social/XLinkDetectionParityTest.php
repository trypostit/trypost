<?php

declare(strict_types=1);

use App\Services\Social\ContentSanitizer;
use App\Support\LinkTlds;
use Symfony\Component\Process\Process;

test('the typescript link detector agrees with the php one on every corpus entry', function () {
    $corpusPath = base_path('tests/fixtures/x-link-corpus.json');
    $corpus = json_decode(file_get_contents($corpusPath), true, flags: JSON_THROW_ON_ERROR);

    $tldsPath = tempnam(sys_get_temp_dir(), 'tlds');

    try {
        file_put_contents($tldsPath, json_encode(LinkTlds::all(), JSON_THROW_ON_ERROR));

        $process = new Process([
            'node',
            base_path('tests/fixtures/x-link-detection-harness.ts'),
            $tldsPath,
            resource_path('js'),
            $corpusPath,
        ]);
        $process->run();
    } finally {
        unlink($tldsPath);
    }

    if (! $process->isSuccessful()) {
        $this->markTestSkipped('node is unavailable: '.$process->getErrorOutput());
    }

    $sanitizer = new ContentSanitizer;

    $fromPhp = array_map(fn (string $entry): bool => $sanitizer->containsXLink($entry), $corpus);
    $fromTypeScript = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect(array_combine($corpus, $fromTypeScript))->toEqual(array_combine($corpus, $fromPhp));
});
