<?php

declare(strict_types=1);

use App\Models\Account;

test('a Stripe customer links to the configured dashboard', function (string $dashboardUrl, ?string $stripeId, ?string $expected) {
    config(['services.stripe.dashboard_url' => $dashboardUrl]);
    $account = Account::factory()->make(['stripe_id' => $stripeId]);

    expect($account->stripeDashboardUrl())->toBe($expected);
})->with([
    'live dashboard' => ['https://dashboard.stripe.com', 'cus_1', 'https://dashboard.stripe.com/customers/cus_1'],
    'test dashboard' => ['https://dashboard.stripe.com/test', 'cus_1', 'https://dashboard.stripe.com/test/customers/cus_1'],
    'no customer' => ['https://dashboard.stripe.com', null, null],
    'no dashboard configured' => ['', 'cus_1', null],
]);
