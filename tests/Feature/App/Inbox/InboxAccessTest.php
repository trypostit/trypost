<?php

declare(strict_types=1);

use App\Actions\Inbox\DispatchInboxBackfill;
use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Status;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
});

test('a mastodon channel without read:notifications has no inbox access and is never synced', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    $account->workspace->owner->update(['current_workspace_id' => $account->workspace_id]);

    expect($account->hasInboxCommentAccess())->toBeFalse();

    Artisan::call('inbox:dispatch-sync');
    Queue::assertNotPushed(SyncInboxAccount::class);

    $this->actingAs($account->workspace->owner->fresh())
        ->get(route('app.inbox.index'))
        ->assertInertia(fn ($page) => $page->where('inboxChannels.0.has_inbox_comment_access', false));
});

test('read or read:notifications grants mastodon inbox access', function (array $scopes): void {
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => $scopes]);

    expect($account->hasInboxCommentAccess())->toBeTrue();
})->with([
    'granular' => [['read:accounts', 'read:statuses', 'write:statuses', 'write:media', 'read:notifications']],
    'umbrella' => [['read', 'write:statuses', 'write:media']],
]);

test('reconnecting a mastodon channel with read:notifications queues a comment backfill', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();

    $account->update(['scopes' => [...$account->scopes, 'read:notifications']]);
    app(DispatchInboxBackfill::class)->handle($account->fresh());

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $account->id
        && $job->kind === ConversationKind::Comment
        && $job->backfill);
});

test('a scope change on a connected channel clears its sync waits, and connecting it again queues its backfill by itself', function (): void {
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['read', 'write:statuses', 'write:media']]);
    $state = InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'next_sync_at' => now()->addHour()]);

    $account->update(['scopes' => [...$account->scopes, 'read:notifications']]);

    expect($state->fresh()->next_sync_at)->toBeNull();

    $account->update(['status' => Status::TokenExpired]);
    Queue::fake();

    $account->update(['status' => Status::Connected]);

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $account->id && $job->backfill);
});
