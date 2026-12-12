<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

test('the typescript micros formatter agrees with php on every corpus amount', function () {
    $node = (new ExecutableFinder)->find('node');

    if (blank($node)) {
        $this->markTestSkipped('node is unavailable');
    }

    $corpusPath = base_path('tests/fixtures/micros-corpus.json');
    $amounts = collect(json_decode(file_get_contents($corpusPath), true, flags: JSON_THROW_ON_ERROR))->pluck('micros');

    $process = (new Process([
        $node,
        base_path('tests/fixtures/micros-harness.ts'),
        resource_path('js/lib/app/micros.ts'),
        $corpusPath,
    ]))->mustRun();

    $fromTypeScript = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect($amounts->combine($fromTypeScript)->all())->toBe($amounts->combine($amounts->map(Micros::format(...)))->all());
});
