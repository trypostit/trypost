<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\Wallet\Micros;

function unfundedInboxSyncState(SocialAccount $channel, ConversationKind $kind = ConversationKind::Comment, array $attributes = []): InboxSyncState
{
    return InboxSyncState::factory()->create([
        'social_account_id' => $channel->id,
        'kind' => $kind,
        'next_sync_at' => now()->addHour(),
        'sync_error' => SyncError::Unfunded,
        ...$attributes,
    ]);
}

test('a credit brings forward the X inbox sync of channels with the inbox on', function (): void {
    $this->freezeSecond();
    $owner = workspaceOwner();
    $workspace = $owner->currentWorkspace;
    $account = $workspace->account;
    fundWalletThroughLedger($account->wallet, Micros::fromDollars(10));
    $otherWorkspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);

    $channel = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id, 'x_inbox_enabled_at' => now()]);
    $secondChannel = SocialAccount::factory()->x()->create(['workspace_id' => $otherWorkspace->id, 'x_inbox_enabled_at' => now()]);
    $comments = unfundedInboxSyncState($channel);
    $messages = unfundedInboxSyncState($channel, ConversationKind::DirectMessage);
    $secondWorkspaceState = unfundedInboxSyncState($secondChannel);
    $untouched = collect([
        unfundedInboxSyncState(SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id])),
        unfundedInboxSyncState(SocialAccount::factory()->bluesky()->create(['workspace_id' => $workspace->id, 'x_inbox_enabled_at' => now()])),
        unfundedInboxSyncState(SocialAccount::factory()->x()->create(['x_inbox_enabled_at' => now()])),
    ]);

    app()->call([new QueueXReadsAfterCredit($account->id), 'handle']);

    foreach ([$comments, $messages, $secondWorkspaceState] as $state) {
        expect($state->refresh()->next_sync_at->equalTo(now()))->toBeTrue();
    }

    foreach ($untouched as $state) {
        expect($state->refresh()->next_sync_at->equalTo(now()->addHour()))->toBeTrue();
    }
});

test('a credit leaves alone the X inbox syncs waiting on a rate limit or a failure backoff', function (): void {
    $this->freezeSecond();
    $owner = workspaceOwner();
    $account = $owner->currentWorkspace->account;
    fundWalletThroughLedger($account->wallet, Micros::fromDollars(10));
    $channel = SocialAccount::factory()->x()->create(['workspace_id' => $owner->current_workspace_id, 'x_inbox_enabled_at' => now()]);
    $unfunded = unfundedInboxSyncState($channel);
    $rateLimited = unfundedInboxSyncState($channel, ConversationKind::DirectMessage, ['sync_error' => null]);
    $backingOff = unfundedInboxSyncState($channel, ConversationKind::Mention, ['sync_error' => null, 'last_error' => 'X refused the inbox read (503).', 'consecutive_failures' => 2]);

    app()->call([new QueueXReadsAfterCredit($account->id), 'handle']);

    expect($unfunded->refresh()->next_sync_at->equalTo(now()))->toBeTrue()
        ->and($rateLimited->refresh()->next_sync_at->equalTo(now()->addHour()))->toBeTrue()
        ->and($backingOff->refresh()->next_sync_at->equalTo(now()->addHour()))->toBeTrue()
        ->and(walletLedgerFailedChecks($account->wallet))->toBe([]);
});
