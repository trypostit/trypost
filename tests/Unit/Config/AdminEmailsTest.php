<?php

declare(strict_types=1);

test('ADMIN_EMAILS is read as a list of trimmed lowercase addresses', function () {
    $config = configWith('admin', ['ADMIN_EMAILS' => ' Admin@TryPost.test, ,ops@trypost.test ']);

    expect($config['emails'])->toBe(['admin@trypost.test', 'ops@trypost.test']);
});

test('ADMIN_EMAILS is empty when no addresses are configured', function (string $emails) {
    $config = configWith('admin', ['ADMIN_EMAILS' => $emails]);

    expect($config['emails'])->toBe([]);
})->with(['', '(null)']);
