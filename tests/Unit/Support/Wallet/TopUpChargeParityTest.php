<?php

declare(strict_types=1);

use App\Support\Wallet\TopUpCharge;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

test('the reais the add funds dialog shows are the reais php charges', function (int $dollars, float $rate) {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('node is unavailable');
    }

    $process = (new Process([
        $node,
        base_path('tests/fixtures/top-up-charge-harness.ts'),
        resource_path('js/lib/app/topUpCharge.ts'),
        (string) $dollars,
        (string) $rate,
    ]))->mustRun();

    expect((int) trim($process->getOutput()))->toBe(TopUpCharge::inReais($dollars * 100, $rate)->amount);
})->with([
    [25, 5.4321],
    [10, 5.5],
    [1000, 5.35],
    [37, 5.12345],
    [100, 4.99999],
    [999, 6.1],
]);
