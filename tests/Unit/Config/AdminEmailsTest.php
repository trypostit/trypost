<?php

declare(strict_types=1);

test('ADMIN_EMAILS is read as a list of trimmed lowercase addresses', function () {
    $config = trypostConfigWith(['ADMIN_EMAILS' => ' Admin@TryPost.test, ,ops@trypost.test ']);

    expect($config['admin']['emails'])->toBe(['admin@trypost.test', 'ops@trypost.test']);
});

test('ADMIN_EMAILS is empty when no addresses are configured', function (string $emails) {
    $config = trypostConfigWith(['ADMIN_EMAILS' => $emails]);

    expect($config['admin']['emails'])->toBe([]);
})->with(['', '(null)']);
