<?php

declare(strict_types=1);

use App\Console\Commands\Inbox\DispatchInboxSync;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Support\Social\BlueskyTokenScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);

    fakeInboxDriver(new class implements InboxDriver
    {
        public function conversationKinds(): array
        {
            return [ConversationKind::Comment, ConversationKind::DirectMessage];
        }

        public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
        {
            return InboxSyncRead::caughtUp([], $cursor);
        }

        public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
        {
            return new SentMessage('id', null, CarbonImmutable::now());
        }

        public function replyLimit(SocialAccount $account): MessageLimit
        {
            return new MessageLimit(1000, ReplyLengthUnit::Characters);
        }

        public function prefillsMention(): bool
        {
            return false;
        }
    });
});

test('a Meta channel has direct message access only with every direct message scope granted', function (): void {
    $account = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create();

    expect($account->hasInboxAccessFor(ConversationKind::DirectMessage))->toBeFalse()
        ->and(app(InboxDrivers::class)->enabledKinds($account))->not->toContain(ConversationKind::DirectMessage);

    $account->update(['scopes' => [...$account->scopes, 'pages_messaging']]);

    expect($account->fresh()->hasInboxAccessFor(ConversationKind::DirectMessage))->toBeTrue()
        ->and(app(InboxDrivers::class)->enabledKinds($account->fresh()))->toContain(ConversationKind::DirectMessage);
});

test('a Bluesky token allows direct messages only when its scope grants direct message access', function (string $scope, bool $allowed): void {
    $account = SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope($scope)]);

    expect($account->hasInboxAccessFor(ConversationKind::DirectMessage))->toBe($allowed)
        ->and(in_array(ConversationKind::DirectMessage, app(InboxDrivers::class)->enabledKinds($account), true))->toBe($allowed);
})->with([
    'app password' => ['com.atproto.appPass', false],
    'app password with direct message access' => ['com.atproto.appPassPrivileged', true],
    'account password' => ['com.atproto.access', true],
]);

test('a token that is not a JWT never allows direct messages', function (): void {
    expect(BlueskyTokenScope::allowsDirectMessages('not-a-jwt'))->toBeFalse()
        ->and(BlueskyTokenScope::allowsDirectMessages(null))->toBeFalse();
});

test('Mastodon direct messages need the statuses read scope the channel already has', function (): void {
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['read:accounts', 'read:statuses', 'write:statuses', 'read:notifications']]);

    expect($account->hasInboxAccessFor(ConversationKind::DirectMessage))->toBeTrue();
});

test('the direct message sync stops before any request without direct message access', function (): void {
    $account = SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope('com.atproto.appPass')]);
    Http::fake();

    (new SyncInboxAccount($account->id, ConversationKind::DirectMessage))->handle();

    Http::assertNothingSent();
    expect($account->inboxSyncStates()->where('kind', ConversationKind::DirectMessage->value)->exists())->toBeFalse();
});

test('the dispatcher queues a direct message sync only for channels with direct message access', function (): void {
    Queue::fake();
    $without = SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope('com.atproto.appPass')]);
    $with = SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope('com.atproto.appPassPrivileged')]);

    $this->artisan('inbox:dispatch-sync')->assertSuccessful();

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job) => $job->socialAccountId === $with->id && $job->kind === ConversationKind::DirectMessage);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job) => $job->socialAccountId === $without->id && $job->kind === ConversationKind::DirectMessage);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job) => $job->socialAccountId === $without->id && $job->kind === ConversationKind::Comment);
});

test('the dispatcher puts off a kind the channel has no access to while the others still sync', function (): void {
    Queue::fake();
    $this->freezeSecond();
    $account = SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope('com.atproto.appPass')]);

    $this->artisan('inbox:dispatch-sync')->assertSuccessful();

    expect(InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', ConversationKind::DirectMessage)->sole()->next_sync_at->equalTo(now()->addHours(DispatchInboxSync::NO_ACCESS_RECHECK_HOURS)))->toBeTrue();
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job) => $job->socialAccountId === $account->id && $job->kind === ConversationKind::Comment);

    $this->artisan('inbox:dispatch-sync')->assertSuccessful();

    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job) => $job->socialAccountId === $account->id && $job->kind === ConversationKind::DirectMessage);
});

test('direct messages poll on their own interval', function (): void {
    config()->set('trypost.inbox.poll_minutes.messages.bluesky', 5);
    $account = SocialAccount::factory()->bluesky()->create();

    expect(SyncInboxAccount::pollMinutes($account, ConversationKind::DirectMessage, null))->toBe(5)
        ->and(SyncInboxAccount::pollMinutes($account, ConversationKind::Comment, null))->toBe((int) config('trypost.inbox.poll_minutes.bluesky'));
});
