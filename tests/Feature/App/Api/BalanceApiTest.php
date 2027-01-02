<?php

declare(strict_types=1);

use App\Models\Wallet;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]));

function balanceApiGet(string $token): TestResponse
{
    return test()->withHeaders(['Authorization' => "Bearer {$token}"])->getJson(route('api.balance.show'), ['HTTP_HOST' => 'api.trypost.test']);
}

test('the balance endpoint shows the balance and auto top-up of the account that owns the workspace', function (): void {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    Wallet::factory()->withBalance(12_345_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $result['workspace']->account_id]);

    balanceApiGet($result['plain_token'])->assertOk()->assertExactJson([
        'balance' => 12.345,
        'balance_formatted' => '$12.345',
        'auto_top_up' => [
            'enabled' => true,
            'threshold' => 5,
            'amount' => 10,
            'monthly_limit' => 50,
        ],
    ]);
});

test('a new account reads as an empty balance with auto top-up off', function (): void {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);

    balanceApiGet($result['plain_token'])->assertOk()->assertJsonPath('balance', 0)->assertJsonPath('auto_top_up.enabled', false);
});

test('a token bound to a workspace of another account reads no balance', function (): void {
    $own = createApiTestToken();
    subscribeAccount($own['workspace']->account);
    Wallet::factory()->withBalance(9_000_000)->create(['account_id' => $own['workspace']->account_id]);
    $other = createApiTestToken();
    subscribeAccount($other['workspace']->account);
    Wallet::factory()->withBalance(3_000_000)->create(['account_id' => $other['workspace']->account_id]);
    $other['workspace']->members()->attach($own['user']->id, membershipPivot('admin'));

    balanceApiGet(passportToken($own['user'], $other['workspace']))
        ->assertForbidden()
        ->assertJsonMissingPath('balance');
});

test('the balance endpoint needs a token', function (): void {
    test()->getJson(route('api.balance.show'), ['HTTP_HOST' => 'api.trypost.test'])->assertUnauthorized();
});

test('the balance endpoint is not there with the wallet off', function (): void {
    config(['trypost.wallet.enabled' => false]);
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);

    balanceApiGet($result['plain_token'])->assertNotFound();
});

test('a member token cannot read the balance', function (): void {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    $member = workspaceMember($result['workspace']);

    balanceApiGet(passportToken($member, $result['workspace']))->assertForbidden();
});
