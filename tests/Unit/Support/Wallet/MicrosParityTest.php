<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;

test('the typescript micros formatter agrees with php on every corpus amount', function (): void {
    $amounts = microsCorpus()->pluck('micros');

    $fromTypeScript = callTypeScript('lib/money', 'currencyFromMicros', $amounts->map(fn (int $micros): array => [$micros])->all());

    expect($amounts->combine($fromTypeScript)->all())->toBe($amounts->combine($amounts->map(Micros::format(...)))->all());
});
