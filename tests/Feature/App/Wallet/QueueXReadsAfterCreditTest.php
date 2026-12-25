<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\Wallet\Micros;

function inboxStateWaiting(SocialAccount $channel, ConversationKind $kind = ConversationKind::Comment): InboxSyncState
{
    return InboxSyncState::factory()->create([
        'social_account_id' => $channel->id,
        'kind' => $kind,
        'next_sync_at' => now()->addHour(),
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
    $comments = inboxStateWaiting($channel);
    $messages = inboxStateWaiting($channel, ConversationKind::DirectMessage);
    $secondWorkspaceState = inboxStateWaiting($secondChannel);
    $untouched = collect([
        inboxStateWaiting(SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id])),
        inboxStateWaiting(SocialAccount::factory()->bluesky()->create(['workspace_id' => $workspace->id, 'x_inbox_enabled_at' => now()])),
        inboxStateWaiting(SocialAccount::factory()->x()->create(['x_inbox_enabled_at' => now()])),
    ]);

    app()->call([new QueueXReadsAfterCredit($account->id), 'handle']);

    foreach ([$comments, $messages, $secondWorkspaceState] as $state) {
        expect($state->refresh()->next_sync_at->equalTo(now()))->toBeTrue();
    }

    foreach ($untouched as $state) {
        expect($state->refresh()->next_sync_at->equalTo(now()->addHour()))->toBeTrue();
    }
});
