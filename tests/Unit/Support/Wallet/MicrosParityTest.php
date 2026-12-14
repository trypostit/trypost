<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;

test('the typescript micros formatter agrees with php on every corpus amount', function () {
    $amounts = microsCorpus()->pluck('micros');

    $fromTypeScript = runTypeScriptHarness('micros', ['amounts' => $amounts->all()]);

    expect($amounts->combine($fromTypeScript)->all())->toBe($amounts->combine($amounts->map(Micros::format(...)))->all());
});
