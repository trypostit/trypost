<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

test('the typescript micros formatter agrees with php', function (int $micros) {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('node is unavailable');
    }

    $process = (new Process([
        $node,
        base_path('tests/fixtures/micros-harness.ts'),
        resource_path('js/lib/app/micros.ts'),
        (string) $micros,
    ]))->mustRun();

    expect(trim($process->getOutput()))->toBe(Micros::format($micros));
})->with('micros formats');
