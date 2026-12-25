<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    switchInboxOnlyOn(Platform::X);
    Queue::fake([CheckWalletBalance::class]);
    Notification::fake();
    Exceptions::fake();
    Sleep::fake();
    $this->freezeSecond();

    $this->account = SocialAccount::factory()->x()->withDirectMessageScopes()->create([
        'platform_user_id' => '1',
        'username' => 'brand',
        'x_inbox_enabled_at' => now()->subHour(),
    ]);
    subscribeAccount($this->account->workspace->account);
    $this->wallet = fundWalletThroughLedger($this->account->workspace->account->wallet, 10_000_000);
    $this->api = config('trypost.platforms.x.api');
});

function xSyncState(SocialAccount $account, ConversationKind $kind): InboxSyncState
{
    return InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', $kind)->sole();
}

function xSyncRefundedMicros(): int
{
    return (int) WalletTransaction::query()->where('type', TransactionType::Refund)->sum('amount_micros');
}

test('a poll the balance cannot cover is marked as waiting for funds', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 1_000);
    Http::fake();

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->last_error)->toBe(InboxSyncState::UNFUNDED)
        ->and($state->syncError())->toBeNull()
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('a poll that reads again clears the waiting for funds mark', function (): void {
    InboxSyncState::factory()->create([
        'social_account_id' => $this->account->id,
        'kind' => ConversationKind::Comment,
        'cursor' => '900',
        'last_error' => InboxSyncState::UNFUNDED,
    ]);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['meta' => ['result_count' => 0]])]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect(xSyncState($this->account, ConversationKind::Comment)->last_error)->toBeNull()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('x refusing direct messages for good shows messages as unavailable without reporting it', function (): void {
    Http::fake(["{$this->api}/dm_events*" => Http::response(['title' => 'Forbidden'], 403)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage);

    $state = xSyncState($this->account, ConversationKind::DirectMessage);
    expect($state->syncError())->toBe(SyncError::MessagesUnavailable)
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and(xSyncRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertNothingReported();
});

test('a read x refuses with 401 is refunded and expires the channel', function (): void {
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['title' => 'Unauthorized'], 401)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect($this->account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(xSyncRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a mentions read x limits is refunded and comes back when the limit resets', function (): void {
    $resetAt = now()->addMinutes(40);
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['title' => 'Too Many Requests'], 429, $limited)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->next_sync_at->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and($state->last_error)->not->toBe(InboxSyncState::UNFUNDED)
        ->and(xSyncRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertNothingReported();
});
