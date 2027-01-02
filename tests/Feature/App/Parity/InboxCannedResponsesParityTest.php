<?php

declare(strict_types=1);

use App\Actions\Inbox\ListInboxCannedResponses;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Inbox\CreateInboxCannedResponseTool;
use App\Mcp\Tools\Inbox\DeleteInboxCannedResponseTool;
use App\Mcp\Tools\Inbox\ListInboxCannedResponsesTool;
use App\Mcp\Tools\Inbox\UpdateInboxCannedResponseTool;
use App\Models\InboxCannedResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    ['user' => $this->user, 'workspace' => $this->workspace, 'token' => $this->token] = parityContext();
});

test('a canned response created on the web, the api and mcp is stored the same way', function (): void {
    $payload = ['name' => 'Thanks', 'content' => 'Thanks, {first_name}!'];

    $this->actingAs($this->user)->postJson(route('app.inbox.canned-responses.store'), $payload)->assertCreated();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.canned-responses.store'), $payload)->assertCreated();
    TryPostServer::actingAs($this->user)->tool(CreateInboxCannedResponseTool::class, $payload)->assertOk();

    expect(InboxCannedResponse::query()->get()->map->only(['name', 'content'])->all())->toBe([$payload, $payload, $payload]);
});

test('the web, api and mcp refuse the same payloads with the same message', function (array $payload, string $field): void {
    $web = $this->actingAs($this->user)->postJson(route('app.inbox.canned-responses.store'), $payload)->assertUnprocessable()->json("errors.{$field}.0");
    auth()->forgetGuards();
    $api = $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.canned-responses.store'), $payload)->assertUnprocessable()->json("errors.{$field}.0");
    TryPostServer::actingAs($this->user)->tool(CreateInboxCannedResponseTool::class, $payload)->assertHasErrors([$web]);

    expect($api)->toBe($web)->and(InboxCannedResponse::query()->count())->toBe(0);
})->with([
    'missing name' => [['name' => '', 'content' => 'x'], 'name'],
    'name over 100' => [['name' => str_repeat('a', 101), 'content' => 'x'], 'name'],
    'missing content' => [['name' => 'Ok', 'content' => ''], 'content'],
    'content over 1000' => [['name' => 'Ok', 'content' => str_repeat('a', 1001)], 'content'],
]);

test('updating and deleting through the web, api and mcp give the same result', function (): void {
    [$web, $api, $mcp] = InboxCannedResponse::factory()->count(3)->create(['workspace_id' => $this->workspace->id])->all();
    $payload = ['name' => 'Renamed', 'content' => 'New text'];

    $this->actingAs($this->user)->put(route('app.inbox.canned-responses.update', $web), $payload)->assertRedirect();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->putJson(route('api.inbox.canned-responses.update', $api), $payload)->assertOk();
    TryPostServer::actingAs($this->user)->tool(UpdateInboxCannedResponseTool::class, ['canned_response_id' => $mcp->id, ...$payload])->assertOk();

    expect([$web->fresh()->only(['name', 'content']), $api->fresh()->only(['name', 'content']), $mcp->fresh()->only(['name', 'content'])])->toBe([$payload, $payload, $payload]);

    $this->actingAs($this->user)->delete(route('app.inbox.canned-responses.destroy', $web))->assertRedirect();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->deleteJson(route('api.inbox.canned-responses.destroy', $api))->assertNoContent();
    TryPostServer::actingAs($this->user)->tool(DeleteInboxCannedResponseTool::class, ['canned_response_id' => $mcp->id])->assertOk();

    expect(InboxCannedResponse::query()->count())->toBe(0);
});

test('the web, api and mcp lists share one query, order, search and page size', function (): void {
    config()->set('app.pagination.default', 2);
    InboxCannedResponse::factory()->count(3)->create(['workspace_id' => $this->workspace->id, 'name' => 'Shipping', 'created_at' => now()->startOfSecond()]);
    InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Other', 'content' => 'Nothing']);
    $expected = ListInboxCannedResponses::execute($this->workspace, 'shipping')->limit(2)->pluck('id')->all();

    $web = $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index', ['search' => 'shipping']));
    $web->assertInertia(fn (AssertableInertia $page) => $page->where('cannedResponses.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expected));
    auth()->forgetGuards();

    $api = $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.canned-responses.index', ['search' => 'shipping']))->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);
    TryPostServer::actingAs($this->user)->tool(ListInboxCannedResponsesTool::class, ['search' => 'shipping'])->assertOk()->assertStructuredContent(parityMcpPage('canned_responses', $api));

    expect(collect($api->json('data'))->pluck('id')->all())->toBe($expected)
        ->and(array_keys($api->json('data.0')))->toBe(['id', 'name', 'content', 'created_at', 'updated_at']);
});

test('a search longer than 255 characters is refused on the web, api and mcp', function (): void {
    $search = str_repeat('a', 256);

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index', ['search' => $search]))->assertSessionHasErrors('search');
    auth()->forgetGuards();

    $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.canned-responses.index', ['search' => $search]))->assertUnprocessable()->assertJsonValidationErrors('search');
    TryPostServer::actingAs($this->user)->tool(ListInboxCannedResponsesTool::class, ['search' => $search])->assertHasErrors();
});

test('a canned response of another workspace is not found on the web, api and mcp', function (): void {
    $foreign = InboxCannedResponse::factory()->create();

    $this->actingAs($this->user)->putJson(route('app.inbox.canned-responses.update', $foreign), ['name' => 'X', 'content' => 'Y'])->assertNotFound();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->deleteJson(route('api.inbox.canned-responses.destroy', $foreign))->assertNotFound();
    TryPostServer::actingAs($this->user)->tool(DeleteInboxCannedResponseTool::class, ['canned_response_id' => $foreign->id])->assertHasErrors(['Canned response not found.']);

    expect($foreign->fresh()->trashed())->toBeFalse();
});
