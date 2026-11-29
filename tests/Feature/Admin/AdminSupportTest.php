<?php

declare(strict_types=1);

use App\Models\Account;

test('a Stripe customer links to the Stripe dashboard', function (?string $stripeId, ?string $expected) {
    $account = Account::factory()->make(['stripe_id' => $stripeId]);

    expect($account->stripeDashboardUrl())->toBe($expected);
})->with([
    'customer' => ['cus_1', 'https://dashboard.stripe.com/customers/cus_1'],
    'no customer' => [null, null],
    'empty customer ID' => ['', null],
    'blank customer ID' => [' ', null],
]);
