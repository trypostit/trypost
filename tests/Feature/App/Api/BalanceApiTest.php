<?php

declare(strict_types=1);

use App\Models\Wallet;

beforeEach(fn () => config()->set('trypost.self_hosted', false));

function balanceApiGet(string $token)
{
    return test()->withHeaders(['Authorization' => "Bearer {$token}"])->getJson(route('api.balance.show'), ['HTTP_HOST' => 'api.trypost.test']);
}

test('the balance endpoint shows the balance and auto top-up of the account that owns the workspace', function () {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    Wallet::factory()->withBalance(12_345_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $result['workspace']->account_id]);

    balanceApiGet($result['plain_token'])->assertOk()->assertExactJson([
        'balance_micros' => 12_345_000,
        'balance' => '$12.345',
        'auto_top_up' => [
            'enabled' => true,
            'threshold_micros' => 5_000_000,
            'amount_micros' => 10_000_000,
            'monthly_limit_micros' => 50_000_000,
        ],
    ]);
});

test('an account without a wallet yet reads as an empty balance', function () {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);

    balanceApiGet($result['plain_token'])->assertOk()->assertJsonPath('balance_micros', 0)->assertJsonPath('auto_top_up.enabled', false);
});

test('the balance endpoint needs a token', function () {
    test()->getJson(route('api.balance.show'), ['HTTP_HOST' => 'api.trypost.test'])->assertUnauthorized();
});

test('the balance endpoint is not there on self-hosted', function () {
    config(['trypost.self_hosted' => true]);
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);

    balanceApiGet($result['plain_token'])->assertNotFound();
});

test('a member token cannot read the wallet, as the MCP tool refuses it', function () {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    $member = workspaceMember($result['workspace']);

    balanceApiGet(passportToken($member, $result['workspace']))->assertForbidden();
});
