<?php

declare(strict_types=1);

use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Billing\GetWalletTool;
use App\Models\Wallet;

beforeEach(fn () => config()->set('trypost.self_hosted', false));

test('the wallet tool returns what the API returns', function () {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    Wallet::factory()->withBalance(12_345_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $result['workspace']->account_id]);

    $api = test()->withHeaders(['Authorization' => "Bearer {$result['plain_token']}"])
        ->getJson(route('api.wallet.show'), ['HTTP_HOST' => 'api.trypost.test'])->json();

    TryPostServer::actingAs($result['user'])->tool(GetWalletTool::class, [])
        ->assertOk()
        ->assertStructuredContent($api);
});

test('the wallet tool says there is no wallet on self-hosted', function () {
    config(['trypost.self_hosted' => true]);
    $result = createApiTestToken();

    TryPostServer::actingAs($result['user'])->tool(GetWalletTool::class, [])->assertHasErrors();
});
