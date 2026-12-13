<?php

declare(strict_types=1);

test('TRYPOST_ADMIN_* configure the first account the UserSeeder creates', function () {
    $config = configWith('trypost', [
        'TRYPOST_ADMIN_NAME' => 'Ada Lovelace',
        'TRYPOST_ADMIN_EMAIL' => 'ada@example.com',
        'TRYPOST_ADMIN_PASSWORD' => 'Analytical-Engine-1843',
    ]);

    expect($config['first_user'])->toBe([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'Analytical-Engine-1843',
    ]);
});

test('the first account is unset unless TRYPOST_ADMIN_EMAIL is set', function () {
    $config = configWith('trypost', ['TRYPOST_ADMIN_EMAIL' => '(null)']);

    expect($config['first_user']['email'])->toBeNull()
        ->and($config['first_user']['name'])->toBe('Admin');
});
