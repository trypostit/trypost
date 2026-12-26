<?php

declare(strict_types=1);

use App\Http\Resources\App\InboxCannedResponsesResource;
use App\Models\InboxCannedResponse;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

test('the index lists the workspace canned responses newest first', function (): void {
    $older = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'created_at' => now()->subDay()]);
    $newer = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);
    InboxCannedResponse::factory()->create();

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('app/canned-responses/Index', false)
            ->where('hasData', true)
            ->has('cannedResponses.data', 2)
            ->where('cannedResponses.data.0.id', $newer->id)
            ->where('cannedResponses.data.1.id', $older->id)
            ->where('filters.search', ''));
});

test('the index merges the next page of canned responses by id', function (): void {
    InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);

    $page = $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))->viewData('page');

    expect(data_get($page, 'matchPropsOn'))->toContain('cannedResponses.data.id');
});

test('the first-use state comes from the database, not the search', function (): void {
    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('hasData', false)->has('cannedResponses.data', 0));

    InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Thanks', 'content' => 'Thank you!']);

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index', ['search' => 'nothing matches']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('hasData', true)->has('cannedResponses.data', 0)->where('filters.search', 'nothing matches'));
});

test('the search matches the name or the content', function (): void {
    $byName = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Shipping times', 'content' => 'We ship in 2 days.']);
    $byContent = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refunds', 'content' => 'Refunds take a week, shipping excluded.']);
    InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Thanks', 'content' => 'Thank you!']);

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index', ['search' => 'SHIPPING']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cannedResponses.data', 2)
            ->where('cannedResponses.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$byName->id, $byContent->id])->sort()->values()->all()));
});

test('the index paginates with the app page size', function (): void {
    config()->set('app.pagination.default', 2);
    InboxCannedResponse::factory()->count(3)->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('cannedResponses.data', 2));
});

test('a canned response is created and the page is reloaded without a flash', function (): void {
    $this->actingAs($this->user)
        ->from(route('app.inbox.canned-responses.index'))
        ->post(route('app.inbox.canned-responses.store'), ['name' => 'Thanks', 'content' => 'Thanks, {first_name}!'])
        ->assertRedirect(route('app.inbox.canned-responses.index'))
        ->assertSessionMissing('flash.banner');

    $this->assertDatabaseHas('inbox_canned_responses', ['workspace_id' => $this->workspace->id, 'name' => 'Thanks', 'content' => 'Thanks, {first_name}!']);
});

test('the inbox picker creates a canned response over JSON', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.inbox.canned-responses.store'), ['name' => 'Thanks', 'content' => 'Thank you!'])
        ->assertCreated()
        ->assertJsonPath('name', 'Thanks')
        ->assertJsonPath('content', 'Thank you!')
        ->assertJsonStructure(['id']);
});

test('a canned response is updated', function (): void {
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->put(route('app.inbox.canned-responses.update', $cannedResponse), ['name' => 'Renamed', 'content' => 'New text'])
        ->assertRedirect();

    expect($cannedResponse->fresh()->only(['name', 'content']))->toBe(['name' => 'Renamed', 'content' => 'New text']);
});

test('a canned response is deleted', function (): void {
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->delete(route('app.inbox.canned-responses.destroy', $cannedResponse))->assertRedirect();

    $this->assertSoftDeleted($cannedResponse);
});

test('the name and content are required and limited to 100 and 1000 characters', function (array $payload, string $field): void {
    $this->actingAs($this->user)
        ->postJson(route('app.inbox.canned-responses.store'), [...['name' => 'Thanks', 'content' => 'Thank you!'], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(InboxCannedResponse::query()->count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'long name' => [['name' => str_repeat('a', 101)], 'name'],
    'missing content' => [['content' => ''], 'content'],
    'long content' => [['content' => str_repeat('a', 1001)], 'content'],
]);

test('the limits count characters, so 100 and 1000 emoji still fit', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.inbox.canned-responses.store'), ['name' => str_repeat('😀', 100), 'content' => str_repeat('😀', 1000)])
        ->assertCreated();
});

test('a canned response of another workspace is not found', function (): void {
    $foreign = InboxCannedResponse::factory()->create();

    $this->actingAs($this->user)->putJson(route('app.inbox.canned-responses.update', $foreign), ['name' => 'X', 'content' => 'Y'])->assertNotFound();
    $this->actingAs($this->user)->delete(route('app.inbox.canned-responses.destroy', $foreign))->assertNotFound();

    expect($foreign->fresh()->name)->not->toBe('X')->and($foreign->fresh()->trashed())->toBeFalse();
});

test('a member who needs approval cannot see or manage canned responses', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($member)->get(route('app.inbox.canned-responses.index'))->assertForbidden();
    $this->actingAs($member)->postJson(route('app.inbox.canned-responses.store'), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->actingAs($member)->putJson(route('app.inbox.canned-responses.update', $cannedResponse), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->actingAs($member)->delete(route('app.inbox.canned-responses.destroy', $cannedResponse))->assertForbidden();

    expect(InboxCannedResponse::query()->count())->toBe(1);
});

test('a member who publishes directly manages canned responses', function (): void {
    $member = workspaceMember($this->workspace, 'member');

    $this->actingAs($member)->get(route('app.inbox.canned-responses.index'))->assertOk();
    $this->actingAs($member)->postJson(route('app.inbox.canned-responses.store'), ['name' => 'X', 'content' => 'Y'])->assertCreated();
});

test('canned responses are refused while the inbox is disabled', function (): void {
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))->assertForbidden();
    $this->actingAs($this->user)->postJson(route('app.inbox.canned-responses.store'), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->actingAs($this->user)->putJson(route('app.inbox.canned-responses.update', $cannedResponse), ['name' => 'X', 'content' => 'Y'])->assertForbidden();
    $this->actingAs($this->user)->delete(route('app.inbox.canned-responses.destroy', $cannedResponse))->assertForbidden();

    expect(InboxCannedResponse::query()->count())->toBe(1);
});

test('the inbox page carries the canned responses as a once prop for members who can reply', function (): void {
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Thanks', 'content' => 'Thanks, {first_name}!']);
    InboxCannedResponse::factory()->create();

    $this->actingAs($this->user->fresh())->get(route('app.inbox.list.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cannedResponses', [['id' => $cannedResponse->id, 'name' => 'Thanks', 'content' => 'Thanks, {first_name}!']]));

    $member = workspaceMember($this->workspace, 'approval');

    $this->actingAs($member)->get(route('app.inbox.list.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('cannedResponses', []));
});

test('the canned responses once prop key changes on every create, update and delete', function (): void {
    $keys = [InboxCannedResponsesResource::key($this->workspace)];

    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);
    $keys[] = InboxCannedResponsesResource::key($this->workspace);

    $cannedResponse->update(['name' => 'Renamed']);
    $keys[] = InboxCannedResponsesResource::key($this->workspace);

    $cannedResponse->delete();
    $keys[] = InboxCannedResponsesResource::key($this->workspace);

    expect(array_unique($keys))->toHaveCount(4);
});

test('two edits of a canned response within one second each change its workspace key and no other', function (): void {
    $this->freezeSecond();
    $cannedResponse = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id]);
    $other = Workspace::factory()->create();
    $otherKey = InboxCannedResponsesResource::key($other);
    $keys = [InboxCannedResponsesResource::key($this->workspace)];

    $cannedResponse->update(['name' => 'First']);
    $keys[] = InboxCannedResponsesResource::key($this->workspace);

    $cannedResponse->update(['name' => 'Second']);
    $keys[] = InboxCannedResponsesResource::key($this->workspace);

    expect(array_unique($keys))->toHaveCount(3)
        ->and(InboxCannedResponsesResource::key($other))->toBe($otherKey);
});
