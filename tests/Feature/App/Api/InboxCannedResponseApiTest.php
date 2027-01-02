<?php

declare(strict_types=1);

use App\Models\InboxCannedResponse;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->api = createApiTestToken();
    $this->headers = ['Authorization' => "Bearer {$this->api['plain_token']}"];
});

test('list canned responses newest first', function (): void {
    $older = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id, 'created_at' => now()->subDay()]);
    $newer = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id]);
    InboxCannedResponse::factory()->create();

    $this->withHeaders($this->headers)->getJson(route('api.inbox.canned-responses.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('meta.per_page', (int) config('app.pagination.default'));
});

test('search canned responses by name or content', function (): void {
    InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id, 'name' => 'Refunds', 'content' => 'We refund in a week.']);
    $match = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id, 'name' => 'Thanks', 'content' => 'Thank you for the kind words!']);

    $this->withHeaders($this->headers)->getJson(route('api.inbox.canned-responses.index', ['search' => 'kind words']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
});

test('create a canned response', function (): void {
    $this->withHeaders($this->headers)->postJson(route('api.inbox.canned-responses.store'), ['name' => 'Thanks', 'content' => 'Thanks, {first_name}!'])
        ->assertCreated()
        ->assertJsonPath('name', 'Thanks')
        ->assertJsonPath('content', 'Thanks, {first_name}!');

    expect($this->api['workspace']->inboxCannedResponses()->count())->toBe(1);
});

test('create rejects a name over 100 and a content over 1000 characters', function (): void {
    $this->withHeaders($this->headers)->postJson(route('api.inbox.canned-responses.store'), ['name' => str_repeat('a', 101), 'content' => str_repeat('a', 1001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'content']);
});

test('update a canned response', function (): void {
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id]);

    $this->withHeaders($this->headers)->putJson(route('api.inbox.canned-responses.update', $cannedResponse), ['name' => 'Renamed', 'content' => 'New'])
        ->assertOk()
        ->assertJsonPath('name', 'Renamed');
});

test('delete a canned response', function (): void {
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id]);

    $this->withHeaders($this->headers)->deleteJson(route('api.inbox.canned-responses.destroy', $cannedResponse))->assertNoContent();

    $this->assertSoftDeleted($cannedResponse);
});

test('a canned response of another workspace is not found', function (): void {
    $foreign = InboxCannedResponse::factory()->create();

    $this->withHeaders($this->headers)->putJson(route('api.inbox.canned-responses.update', $foreign), ['name' => 'X', 'content' => 'Y'])->assertNotFound();
    $this->withHeaders($this->headers)->deleteJson(route('api.inbox.canned-responses.destroy', $foreign))->assertNotFound();

    expect($foreign->fresh()->trashed())->toBeFalse();
});

test('the canned responses api is refused while no network has the inbox', function (): void {
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->api['workspace']->id]);

    $this->withHeaders($this->headers)->getJson(route('api.inbox.canned-responses.index'))->assertForbidden();
    $this->withHeaders($this->headers)->postJson(route('api.inbox.canned-responses.store'), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->withHeaders($this->headers)->putJson(route('api.inbox.canned-responses.update', $cannedResponse), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->withHeaders($this->headers)->deleteJson(route('api.inbox.canned-responses.destroy', $cannedResponse))->assertForbidden();

    expect(InboxCannedResponse::query()->count())->toBe(1);
});
