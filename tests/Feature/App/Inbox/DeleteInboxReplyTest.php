<?php

declare(strict_types=1);

use App\Actions\Inbox\DeleteInboxReply;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\SocialAccount\Status;
use App\Http\Resources\Api\InboxMessageResource;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->graph = config('trypost.platforms.threads.graph_api');
    $this->account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create([
        'scopes' => ['threads_basic', 'threads_delete'],
        'token_expires_at' => now()->addDays(30),
    ]);
    $this->conversation = InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'workspace_id' => $this->account->workspace_id,
    ]);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->answered()->create([
        'platform_message_id' => 'comment-1',
        'platform_message_hash' => PlatformIdHash::hash('comment-1'),
    ]);
    $this->reply = InboxMessage::factory()->for($this->conversation, 'conversation')->sentFromTryPost()->create([
        'platform_message_id' => 'reply-1',
        'platform_message_hash' => PlatformIdHash::hash('reply-1'),
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'platform_created_at' => now(),
    ]);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
});

function inboxMessageOffersDelete(InboxMessage $message): bool
{
    return (bool) data_get(InboxMessageResource::make($message->fresh())->toArray(Request::create('/')), 'can_delete');
}

test('the owner deletes the channel\'s reply on Threads and it leaves the inbox', function (): void {
    Http::fake(["{$this->graph}/reply-1*" => Http::response(['success' => true, 'deleted_id' => 'reply-1'])]);

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'DELETE'
        && str_starts_with($request->url(), "{$this->graph}/reply-1"));

    expect($this->reply->fresh()->removed_at)->not->toBeNull()
        ->and($this->comment->fresh()->answered_at)->toBeNull();
});

test('a reply Threads refuses to delete stays in the inbox with the error', function (): void {
    Http::fake(["{$this->graph}/reply-1*" => Http::response(['error' => ['code' => 100, 'message' => 'Unsupported delete request']], 400)]);

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertSessionHasErrors(['message' => __('inbox.errors.delete_failed', ['network' => 'Threads'])]);

    expect($this->reply->fresh()->removed_at)->toBeNull();
});

test('a reply Threads cannot delete for now stays in the inbox with the error', function (): void {
    Http::fake(["{$this->graph}/reply-1*" => Http::response(['error' => ['code' => 4, 'message' => 'Application request limit reached']], 400)]);

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertSessionHasErrors(['message' => __('inbox.errors.delete_failed', ['network' => 'Threads'])]);

    expect($this->reply->fresh()->removed_at)->toBeNull();
});

test('a dead token expires the channel and keeps the reply', function (): void {
    Http::fake(["{$this->graph}/reply-1*" => Http::response(['error' => ['code' => 190, 'message' => 'Session expired']], 400)]);

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertSessionHasErrors('message');

    expect($this->reply->fresh()->removed_at)->toBeNull()
        ->and($this->account->fresh()->status)->toBe(Status::TokenExpired);
});

test('only the channel\'s own sent replies can be deleted', function (Closure $message): void {
    Http::fake();
    $target = $message($this);

    expect(inboxMessageOffersDelete($target))->toBeFalse();

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $target))
        ->assertSessionHasErrors(['message' => __('inbox.errors.not_deletable')]);

    Http::assertNothingSent();
})->with([
    'someone else\'s comment' => [fn ($test) => $test->comment],
    'a reply still sending' => [fn ($test) => tap($test->reply, fn (InboxMessage $reply) => $reply->forceFill(['delivery_status' => DeliveryStatus::Sending])->save())],
    'a reply that failed' => [fn ($test) => tap($test->reply, fn (InboxMessage $reply) => $reply->forceFill(['delivery_status' => DeliveryStatus::Failed])->save())],
    'a reply already removed' => [fn ($test) => tap($test->reply, fn (InboxMessage $reply) => $reply->forceFill(['removed_at' => now()])->save())],
    'a reply the network never confirmed' => [fn ($test) => tap($test->reply, fn (InboxMessage $reply) => $reply->forceFill(['platform_message_id' => null])->save())],
]);

test('a Threads channel connected without threads_delete cannot delete', function (): void {
    Http::fake();
    $this->account->forceFill(['scopes' => ['threads_basic']])->save();

    expect(inboxMessageOffersDelete($this->reply))->toBeFalse();

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertSessionHasErrors(['message' => __('inbox.errors.not_deletable')]);

    Http::assertNothingSent();
});

test('a disconnected Threads channel cannot delete', function (): void {
    Http::fake();
    $this->account->forceFill(['status' => Status::Disconnected])->save();

    expect(inboxMessageOffersDelete($this->reply))->toBeFalse();

    Http::assertNothingSent();
});

test('a reply on another network cannot be deleted from the inbox', function (): void {
    $reply = InboxMessage::factory()->sentFromTryPost()->create();
    Http::fake();

    expect(inboxMessageOffersDelete($reply))->toBeFalse()
        ->and(fn () => DeleteInboxReply::execute($reply))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});

test('the channel\'s sent reply offers deleting', function (): void {
    expect(inboxMessageOffersDelete($this->reply))->toBeTrue();
});

test('a member who needs approval cannot delete a reply', function (): void {
    Http::fake();
    $member = workspaceMember($this->conversation->workspace, 'approval');

    $this->actingAs($member)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertForbidden();

    Http::assertNothingSent();
    expect($this->reply->fresh()->removed_at)->toBeNull();
});

test('a reply of another workspace is not found', function (): void {
    Http::fake();
    $workspace = SocialAccount::factory()->create()->workspace;
    $stranger = $workspace->owner;
    $stranger->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($stranger)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertNotFound();

    Http::assertNothingSent();
});

test('a delete Threads answers without success keeps the reply and says so', function (array $answer): void {
    Http::fake(["{$this->graph}/reply-1*" => Http::response($answer)]);

    $this->actingAs($this->user)
        ->delete(route('app.inbox.replies.destroy', $this->reply))
        ->assertSessionHasErrors(['message' => __('inbox.errors.delete_failed', ['network' => 'Threads'])]);

    expect($this->reply->fresh()->removed_at)->toBeNull()
        ->and($this->account->fresh()->status)->toBe(Status::Connected);
})->with([
    'success false' => [['success' => false]],
    'an empty answer' => [[]],
]);
