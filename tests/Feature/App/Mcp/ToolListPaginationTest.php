<?php

declare(strict_types=1);

use App\Features\Inbox;
use App\Mcp\Servers\TryPostServer;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    setInboxNetworksEnabled(true);
    $result = createApiTestToken();
    subscribeAccount($result['user']->account);

    $this->token = mcpBearerToken($result['user'], $result['workspace'])['plain_token'];
    $this->registeredTools = count((new ReflectionClass(TryPostServer::class))->getDefaultProperties()['tools']);
});

/**
 * @param  array<string, mixed>  $params
 */
function listMcpTools(object $test, array $params = []): TestResponse
{
    return $test->withHeaders([
        'Authorization' => "Bearer {$test->token}",
        'Accept' => 'application/json, text/event-stream',
    ])->postJson(route('mcp.trypost'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => (object) $params,
    ])->assertSuccessful();
}

test('tools/list returns every registered tool in one page, without a next cursor', function (): void {
    $response = listMcpTools($this);

    expect($response->json('result.tools'))->toHaveCount($this->registeredTools)
        ->and($response->json('result'))->not->toHaveKey('nextCursor');
});

test('tools/list leaves out the balance tool with the wallet off', function (): void {
    $walletOnTools = collect(listMcpTools($this)->json('result.tools'))->pluck('name');
    config()->set('trypost.wallet.enabled', false);
    $walletOffTools = collect(listMcpTools($this)->json('result.tools'))->pluck('name');

    expect($walletOnTools)->toContain('get-balance-tool')
        ->and($walletOffTools)->not->toContain('get-balance-tool')
        ->and($walletOffTools)->toHaveCount($this->registeredTools - 1);
});

test('a client asking for a bigger page still gets one page of up to 200 tools', function (): void {
    $response = listMcpTools($this, ['per_page' => 1000]);

    expect($response->json('result.tools'))->toHaveCount($this->registeredTools)
        ->and($response->json('result'))->not->toHaveKey('nextCursor');
});

test('a client asking for a smaller page can still follow the cursor', function (): void {
    $first = listMcpTools($this, ['per_page' => 5]);
    $second = listMcpTools($this, ['per_page' => 5, 'cursor' => $first->json('result.nextCursor')]);

    expect($first->json('result.tools'))->toHaveCount(5)
        ->and($first->json('result.nextCursor'))->toBeString()
        ->and($second->json('result.tools'))->toHaveCount(5)
        ->and(collect($second->json('result.tools'))->pluck('name')->intersect(collect($first->json('result.tools'))->pluck('name')))
        ->toBeEmpty();
});

test('tools/list leaves out the inbox and canned response tools for an account without the inbox flag', function (): void {
    $withInbox = collect(listMcpTools($this)->json('result.tools'))->pluck('name');
    defineInboxFlag(false);
    $withoutInbox = collect(listMcpTools($this)->json('result.tools'))->pluck('name');

    expect($withInbox)->toContain('list-inbox-messages-tool', 'list-inbox-canned-responses-tool')
        ->and($withoutInbox)->not->toContain('list-inbox-messages-tool')
        ->and($withoutInbox)->not->toContain('list-inbox-canned-responses-tool')
        ->and($withoutInbox)->toHaveCount($this->registeredTools - 13);
});

test('tools/list leaves out the inbox and canned response tools while no network has the inbox on', function (): void {
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);

    expect(collect(listMcpTools($this)->json('result.tools'))->pluck('name'))
        ->not->toContain('list-inbox-messages-tool')
        ->not->toContain('list-inbox-canned-responses-tool');
});

test('an account without the inbox flag cannot call an inbox tool it kept from an earlier list', function (): void {
    defineInboxFlag(false);

    $this->withHeaders([
        'Authorization' => "Bearer {$this->token}",
        'Accept' => 'application/json, text/event-stream',
    ])->postJson(route('mcp.trypost'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'list-inbox-messages-tool', 'arguments' => (object) []],
    ])->assertJsonPath('error.code', -32602)
        ->assertJsonPath('error.message', 'Tool [list-inbox-messages-tool] not found.')
        ->assertJsonMissingPath('result');
});

test('ChatGPT without a token sees the inbox tools on self-hosted', function (): void {
    Feature::define(Inbox::class);
    config()->set('trypost.self_hosted', true);
    fakeChatGptEgressRanges(['203.0.113.0/24']);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->withHeaders(['Accept' => 'application/json, text/event-stream'])
        ->postJson(route('mcp.trypost'), [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => (object) [],
        ])->assertSuccessful();

    expect(collect($response->json('result.tools'))->pluck('name'))->toContain('list-inbox-messages-tool');
});
