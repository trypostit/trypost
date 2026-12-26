<?php

declare(strict_types=1);

use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Inbox\CreateInboxCannedResponseTool;
use App\Mcp\Tools\Inbox\DeleteInboxCannedResponseTool;
use App\Mcp\Tools\Inbox\ListInboxCannedResponsesTool;
use App\Mcp\Tools\Inbox\UpdateInboxCannedResponseTool;
use App\Models\InboxCannedResponse;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Testing\Fluent\AssertableJson;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->user = $this->user->fresh();
});

test('list canned responses with search and pagination', function (): void {
    config()->set('app.pagination.default', 1);
    InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refunds', 'content' => 'A week.']);
    $match = InboxCannedResponse::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Thanks', 'content' => 'Thank you!']);

    TryPostServer::actingAs($this->user)->tool(ListInboxCannedResponsesTool::class, ['search' => 'thank'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->has('canned_responses', 1)
            ->where('canned_responses.0.id', $match->id)
            ->where('total', 1)
            ->etc());

    TryPostServer::actingAs($this->user)->tool(ListInboxCannedResponsesTool::class, ['page' => 2])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json->has('canned_responses', 1)->where('total', 2)->where('last_page', 2)->etc());
});

test('create, update and delete a canned response', function (): void {
    TryPostServer::actingAs($this->user)->tool(CreateInboxCannedResponseTool::class, ['name' => 'Thanks', 'content' => 'Thanks, {first_name}!'])->assertOk();

    $cannedResponse = InboxCannedResponse::query()->sole();
    expect($cannedResponse->only(['name', 'content']))->toBe(['name' => 'Thanks', 'content' => 'Thanks, {first_name}!']);

    TryPostServer::actingAs($this->user)->tool(UpdateInboxCannedResponseTool::class, ['canned_response_id' => $cannedResponse->id, 'name' => 'Renamed', 'content' => 'New'])->assertOk();
    expect($cannedResponse->fresh()->name)->toBe('Renamed');

    TryPostServer::actingAs($this->user)->tool(DeleteInboxCannedResponseTool::class, ['canned_response_id' => $cannedResponse->id])->assertOk();
    $this->assertSoftDeleted($cannedResponse);
});

test('create refuses a name over 100 and a content over 1000 characters', function (): void {
    TryPostServer::actingAs($this->user)->tool(CreateInboxCannedResponseTool::class, ['name' => str_repeat('a', 101), 'content' => 'x'])->assertHasErrors();
    TryPostServer::actingAs($this->user)->tool(CreateInboxCannedResponseTool::class, ['name' => 'Ok', 'content' => str_repeat('a', 1001)])->assertHasErrors();

    expect(InboxCannedResponse::query()->count())->toBe(0);
});

test('a canned response of another workspace is not found', function (): void {
    $foreign = InboxCannedResponse::factory()->create();

    TryPostServer::actingAs($this->user)->tool(UpdateInboxCannedResponseTool::class, ['canned_response_id' => $foreign->id, 'name' => 'X', 'content' => 'Y'])->assertHasErrors(['Canned response not found.']);
    TryPostServer::actingAs($this->user)->tool(DeleteInboxCannedResponseTool::class, ['canned_response_id' => $foreign->id])->assertHasErrors(['Canned response not found.']);

    expect($foreign->fresh()->trashed())->toBeFalse();
});

test('a member who needs approval is refused', function (): void {
    $member = workspaceMember($this->workspace, 'approval');

    TryPostServer::actingAs($member)->tool(ListInboxCannedResponsesTool::class)->assertHasErrors();
    TryPostServer::actingAs($member)->tool(CreateInboxCannedResponseTool::class, ['name' => 'X', 'content' => 'Y'])->assertHasErrors();

    expect(InboxCannedResponse::query()->count())->toBe(0);
});

test('no tool registers while no network has the inbox', function (): void {
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);

    expect(app(ListInboxCannedResponsesTool::class)->shouldRegister())->toBeFalse()
        ->and(app(CreateInboxCannedResponseTool::class)->shouldRegister())->toBeFalse()
        ->and(app(UpdateInboxCannedResponseTool::class)->shouldRegister())->toBeFalse()
        ->and(app(DeleteInboxCannedResponseTool::class)->shouldRegister())->toBeFalse();
});
