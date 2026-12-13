<?php

declare(strict_types=1);

use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Billing\GetBalanceTool;
use App\Models\Wallet;

beforeEach(fn () => config()->set('trypost.self_hosted', false));

test('the balance tool returns what the API returns', function () {
    $result = createApiTestToken();
    subscribeAccount($result['workspace']->account);
    Wallet::factory()->withBalance(12_345_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $result['workspace']->account_id]);

    $api = test()->withHeaders(['Authorization' => "Bearer {$result['plain_token']}"])
        ->getJson(route('api.balance.show'), ['HTTP_HOST' => 'api.trypost.test'])->json();

    TryPostServer::actingAs($result['user'])->tool(GetBalanceTool::class, [])
        ->assertOk()
        ->assertStructuredContent($api);

    expect($api)->toMatchArray(['balance' => 12.345, 'balance_formatted' => '$12.345']);
});

test('the balance tool cannot be called on self-hosted', function () {
    config(['trypost.self_hosted' => true]);
    $result = createApiTestToken();

    TryPostServer::actingAs($result['user'])->tool(GetBalanceTool::class, [])->assertHasErrors();
});

test('the balance tool names the Retry button that sends a post the balance did not cover', function () {
    expect(app(GetBalanceTool::class)->description())
        ->toContain('Retry button')
        ->not->toContain('Publish again');
});
