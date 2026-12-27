<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Console\Commands\Inbox\DispatchInboxSync;
use App\Dto\Inbox\InboxSyncRead;
use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Status;
use App\Events\InboxUpdated;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\BlueskyPublishException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\Drivers\MastodonInboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Support\Analytics\AnalyticsRateLimits;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    switchInbox(true);
});

test('connecting an enabled channel queues its backfill', function () {
    Queue::fake([SyncInboxAccount::class]);

    $account = SocialAccount::factory()->bluesky()->create();

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $account->id && $job->backfill);
});

test('the inbox off queues nothing', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);

    SocialAccount::factory()->bluesky()->create();

    Queue::assertNotPushed(SyncInboxAccount::class);
});

test('a backfill that fails is reported and never stops the channel from being saved', function () {
    Exceptions::fake();
    Queue::fake([SyncInboxAccount::class]);
    $this->partialMock(InboxDrivers::class)->shouldReceive('enabledKinds')->andThrow(new RuntimeException('Drivers failed.'));

    $account = SocialAccount::factory()->bluesky()->create();

    expect(SocialAccount::query()->whereKey($account->id)->exists())->toBeTrue();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Drivers failed.');
    Queue::assertNotPushed(SyncInboxAccount::class);
});

test('a channel that is not connected queues no backfill', function (Status $status) {
    Queue::fake([SyncInboxAccount::class]);

    SocialAccount::factory()->bluesky()->create(['status' => $status]);

    Queue::assertNotPushed(SyncInboxAccount::class);
})->with([Status::TokenExpired, Status::Disconnected]);

test('a sync stores the messages and the cursor', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root1']);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturn(new InboxSyncRead(
            [inboxIncoming('at://fan/c1')],
            inboxTime('12:00')->toIso8601ZuluString(),
        ));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect(InboxMessage::query()->count())->toBe(1)
        ->and($state->cursor)->toBe(inboxTime('12:00')->toIso8601ZuluString())
        ->and($state->next_sync_at->isFuture())->toBeTrue();
});

test('a backfill of a network that does not bill its reads reads the backfill window again instead of its stored cursor', function (bool $backfill, ?string $cursor) {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'cursor' => 'c-old', 'backfilled_at' => now()->subDay()]);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->withArgs(fn (SocialAccount $polled, ConversationKind $kind, ?string $polledCursor): bool => $polledCursor === $cursor)
        ->andReturn(new InboxSyncRead([], 'c-new'));

    (new SyncInboxAccount($account->id, ConversationKind::Comment, $backfill))->handle();

    expect(InboxSyncState::query()->sole()->cursor)->toBe('c-new');
})->with([
    'a backfill' => [true, null],
    'a poll' => [false, 'c-old'],
]);

test('a sync that stopped at the network limit keeps what it read and comes back when the limit lifts', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root1']);
    $retryAt = now()->addMinutes(4)->startOfSecond();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturn(new InboxSyncRead([inboxIncoming('at://fan/c1')], 'partial', $retryAt));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect(InboxMessage::query()->count())->toBe(1)
        ->and($state->cursor)->toBe('partial')
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->getTimestamp())->toBe($retryAt->getTimestamp());
});

test('an expired token marks the channel and stops', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->andThrow(new TokenExpiredException('expired'));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect($account->fresh()->status)->toBe(Status::TokenExpired);
});

test('an unavailable platform backs the channel off', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->andThrow(new PlatformUnavailableException('down'));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect($state->consecutive_failures)->toBe(1)
        ->and($state->last_error)->toBe('down')
        ->and($state->next_sync_at->isFuture())->toBeTrue();
});

test('the dispatcher queues only due enabled channels', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $due = SocialAccount::factory()->bluesky()->create();
    $later = SocialAccount::factory()->bluesky()->create();
    InboxSyncState::factory()->create(['social_account_id' => $due->id, 'next_sync_at' => now()->subMinute(), 'backfilled_at' => now()->subHour()]);
    InboxSyncState::factory()->create(['social_account_id' => $later->id, 'next_sync_at' => now()->addMinutes(10), 'backfilled_at' => now()->subHour()]);

    switchInbox(true);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => ! $job->backfill && $job->socialAccountId === $due->id);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => ! $job->backfill && $job->socialAccountId === $later->id);
    expect(InboxSyncState::query()->where('social_account_id', $due->id)->where('kind', ConversationKind::Comment)->sole()->next_sync_at->isFuture())->toBeTrue();
});

test('the dispatcher backfills a channel that never finished its backfill', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $pending = SocialAccount::factory()->bluesky()->create();
    $done = SocialAccount::factory()->bluesky()->create();
    InboxSyncState::factory()->create(['social_account_id' => $pending->id, 'next_sync_at' => now()->subMinute(), 'backfilled_at' => null]);
    InboxSyncState::factory()->create(['social_account_id' => $done->id, 'next_sync_at' => now()->subMinute(), 'backfilled_at' => now()->subHour()]);
    switchInbox(true);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->backfill && $job->socialAccountId === $pending->id);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => ! $job->backfill && $job->socialAccountId === $done->id);
});

test('reconnecting a channel queues exactly one backfill per kind', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create(['status' => Status::TokenExpired]);
    switchInbox(true);

    $account->update(['status' => Status::Connected]);

    Queue::assertPushed(SyncInboxAccount::class, 2);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->backfill && $job->socialAccountId === $account->id && $job->kind === ConversationKind::Comment);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->backfill && $job->socialAccountId === $account->id && $job->kind === ConversationKind::Mention);
});

test('disconnecting a channel deletes its conversations', function () {
    Queue::fake([SyncInboxAccount::class]);
    $conversation = InboxConversation::factory()->create();
    $user = $conversation->workspace->owner;
    $user->update(['current_workspace_id' => $conversation->workspace_id]);

    $this->actingAs($user)->delete(route('app.channels.disconnect', $conversation->socialAccount));

    expect(InboxConversation::query()->count())->toBe(0);
});

test('pruning removes messages past the retention', function () {
    $old = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(13)]);
    $kept = InboxMessage::factory()->create(['platform_created_at' => now()->subMonth()]);

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxMessage::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(InboxConversation::query()->whereKey($old->inbox_conversation_id)->exists())->toBeFalse();
});

test('pruning keeps a thread whose newest reply is still within the retention', function () {
    $root = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(14)]);
    $child = InboxMessage::factory()->for($root->conversation, 'conversation')->create(['parent_id' => $root->id, 'root_id' => $root->id, 'platform_created_at' => now()->subMonths(13)]);
    $recent = InboxMessage::factory()->for($root->conversation, 'conversation')->create(['parent_id' => $child->id, 'root_id' => $root->id, 'platform_created_at' => now()->subMonth()]);

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxMessage::query()->pluck('id')->sort()->values()->all())->toBe(collect([$root->id, $child->id, $recent->id])->sort()->values()->all())
        ->and($recent->fresh()->root_id)->toBe($root->id);
});

test('pruning deletes a whole old thread, grandchildren included', function () {
    $root = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(15)]);
    $child = InboxMessage::factory()->for($root->conversation, 'conversation')->create(['parent_id' => $root->id, 'root_id' => $root->id, 'platform_created_at' => now()->subMonths(14)]);
    InboxMessage::factory()->for($root->conversation, 'conversation')->create(['parent_id' => $child->id, 'root_id' => $root->id, 'platform_created_at' => now()->subMonths(13)]);

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxMessage::query()->count())->toBe(0);
});

test('pruning part of a conversation recounts what is left', function () {
    $old = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(13)]);
    $conversation = $old->conversation;
    $recent = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_created_at' => now()->subDay()]);
    RecountInboxConversation::execute($conversation);

    expect($conversation->fresh()->open_count)->toBe(2);

    $this->artisan('inbox:prune')->assertSuccessful();

    $conversation->refresh();

    expect($conversation->open_count)->toBe(1)
        ->and($conversation->message_count)->toBe(1)
        ->and($conversation->last_message_at->equalTo($recent->platform_created_at))->toBeTrue();
});

test('pruning goes through every batch of old threads', function () {
    $conversation = InboxConversation::factory()->create();
    InboxMessage::factory()->count(501)->for($conversation, 'conversation')->create(['platform_created_at' => now()->subMonths(13)]);

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxMessage::query()->count())->toBe(0)
        ->and(InboxConversation::query()->count())->toBe(0);
});

test('the inbox sync runs every minute and the prune daily, each on one server', function (string $command, string $expression, string $timezone) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', $command));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->timezone)->toBe($timezone)
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
})->with([
    'sync' => ['inbox:dispatch-sync', '* * * * *', 'UTC'],
    'prune' => ['inbox:prune', '30 3 * * *', 'UTC'],
]);

test('a sync broadcasts once per touched conversation after the batch', function () {
    Queue::fake([SyncInboxAccount::class]);
    Event::fake([InboxUpdated::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root1']);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->twice()->andReturn(new InboxSyncRead(
            [inboxIncoming('at://fan/c1'), inboxIncoming('at://fan/c2', 'at://fan/c1', at: inboxTime('11:00'))],
            inboxTime('12:00')->toIso8601ZuluString(),
        ));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    Event::assertDispatchedTimes(InboxUpdated::class, 1);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    Event::assertDispatchedTimes(InboxUpdated::class, 1);
});

test('a sync polls the kind it was queued for', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->withArgs(fn (SocialAccount $polled, ConversationKind $kind): bool => $kind === ConversationKind::Comment)
        ->andReturn(new InboxSyncRead([], null));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(InboxSyncState::query()->sole()->kind)->toBe(ConversationKind::Comment);
});

test('a kind the driver does not read is skipped', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->never();

    (new SyncInboxAccount($account->id, ConversationKind::Review))->handle();

    expect(InboxSyncState::query()->count())->toBe(0);
});

test('one channel queues one sync per kind with its own state', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    switchInbox(true);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment, ConversationKind::Mention]);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertPushed(SyncInboxAccount::class, 2);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->kind === ConversationKind::Mention && $job->backfill);
    expect(InboxSyncState::query()->where('social_account_id', $account->id)->pluck('kind')->all())
        ->toEqualCanonicalizing([ConversationKind::Comment, ConversationKind::Mention])
        ->and((new SyncInboxAccount($account->id, ConversationKind::Comment))->uniqueId())
        ->not->toBe((new SyncInboxAccount($account->id, ConversationKind::Mention))->uniqueId());
});

test('the dispatcher skips workspaces without app access', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    config()->set('trypost.self_hosted', false);
    $account->workspace->account->subscriptions()->delete();
    switchInbox(true);

    expect($account->workspace->account->fresh()->hasAppAccess())->toBeFalse();

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertNotPushed(SyncInboxAccount::class);
});

test('a cursor longer than 512 characters is stored and read back', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $cursor = json_encode(['notifications' => '1', 'statuses' => '2', 'backlog' => array_map(fn (int $i): string => (string) (113000000000000000 + $i), range(1, 400))]);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturn(new InboxSyncRead([], $cursor));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(strlen($cursor))->toBeGreaterThan(512)
        ->and(InboxSyncState::query()->sole()->fresh()->cursor)->toBe($cursor)
        ->and(InboxSyncState::query()->sole()->last_error)->toBeNull();
});

test('rolling the cursor column back first clears the cursors that would no longer fit', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $long = InboxSyncState::query()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'cursor' => str_repeat('9', 600)]);
    $short = InboxSyncState::query()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Mention, 'cursor' => 'n1']);
    $migration = require database_path('migrations/2026_10_17_031107_widen_inbox_sync_states_cursor.php');

    $migration->clearCursorsLongerThan(512);

    expect($long->fresh()->cursor)->toBeNull()
        ->and($short->fresh()->cursor)->toBe('n1');
});

test('an inbox sync spends the same per-host counter as the analytics jobs', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturn(new InboxSyncRead([], null));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(RateLimiter::attempts(AnalyticsRateLimits::sharedHostGuard($account)['key']))->toBe(1);
});

test('an inbox sync spends the per-host counter once for each request it sends to that host', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->mastodon()->withInboxCommentScopes()->create();
    $instance = $account->mastodon_instance;
    Http::fake();
    $this->mock(MastodonInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturnUsing(function () use ($instance): InboxSyncRead {
            Http::get("{$instance}/api/v1/notifications");
            Http::get("{$instance}/api/v1/statuses/1/context");
            Http::get("{$instance}/api/v1/statuses/2/context");
            Http::get('https://elsewhere.example/api');

            return new InboxSyncRead([], null);
        });

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(RateLimiter::attempts(AnalyticsRateLimits::sharedHostGuard($account)['key']))->toBe(3);
});

test('an inbox sync waits while the host is at its shared limit', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $guard = AnalyticsRateLimits::sharedHostGuard($account);
    foreach (range(1, $guard['limit']->maxAttempts) as $attempt) {
        RateLimiter::hit($guard['key'], $guard['limit']->decaySeconds);
    }
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->never();

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(InboxSyncState::query()->sole()->next_sync_at->isFuture())->toBeTrue();
});

test('the dispatcher puts off a channel without inbox access instead of reloading it every minute', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['write:statuses']]);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertNotPushed(SyncInboxAccount::class);
    expect(InboxSyncState::query()->where('social_account_id', $account->id)->get())->not->toBeEmpty()
        ->each(fn ($state) => $state->next_sync_at->isAfter(now()->addHours(23))->toBeTrue());
});

test('the dispatcher puts off a workspace without app access for an hour', function () {
    switchInbox(false);
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    config()->set('trypost.self_hosted', false);
    $account->workspace->account->subscriptions()->delete();
    switchInbox(true);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    $state = InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', ConversationKind::Comment)->sole();
    expect($state->next_sync_at->isFuture())->toBeTrue()
        ->and($state->next_sync_at->isBefore(now()->addHours(2)))->toBeTrue();
});

test('a due state of a kind its driver does not read is not loaded and its wait clears on reconnect', function () {
    $account = SocialAccount::factory()->bluesky()->create();
    Queue::fake([SyncInboxAccount::class]);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment]);
    InboxSyncState::query()->where('social_account_id', $account->id)->delete();
    InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'next_sync_at' => now()->addHour(), 'backfilled_at' => now()]);
    $mention = InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Mention, 'next_sync_at' => now()->subMinute(), 'backfilled_at' => now()]);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertNotPushed(SyncInboxAccount::class);

    $account->update(['status' => Status::TokenExpired]);
    $account->update(['status' => Status::Connected]);

    expect($mention->refresh()->next_sync_at)->toBeNull();
});

test('a poll refused at the network limit waits until the limit lifts and is not reported', function () {
    $this->freezeSecond();
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $limit = new BlueskyPublishException('Slow down.', ErrorCategory::RateLimit);
    $limit->retryAt = now()->addMinutes(30);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->andThrow($limit);
    Exceptions::fake();

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect($state->consecutive_failures)->toBe(1)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(30)))->toBeTrue();
    Exceptions::assertNothingReported();
});

test('the wait after failures in a row stops growing at an hour', function () {
    $this->freezeSecond();
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'consecutive_failures' => 9]);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->andThrow(new PlatformUnavailableException('down'));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect($state->consecutive_failures)->toBe(10)
        ->and($state->next_sync_at->equalTo(now()->addHour()))->toBeTrue();
});

test('a sync queued for a channel the inbox no longer reads polls nothing', function (Closure $change) {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])->shouldNotReceive('poll');
    $change($account);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(InboxSyncState::query()->exists())->toBeFalse();
})->with([
    'token expired' => [fn (SocialAccount $account) => $account->forceFill(['status' => Status::TokenExpired])->save()],
    'disconnected' => [fn (SocialAccount $account) => $account->forceFill(['status' => Status::Disconnected])->save()],
    'deleted' => [fn (SocialAccount $account) => $account->delete()],
    'inbox turned off' => [fn () => switchInbox(false)],
    'no app access' => [function (SocialAccount $account): void {
        config()->set('trypost.self_hosted', false);
        $account->workspace->account->subscriptions()->delete();
    }],
]);

test('a sync that dies before it has a state records nothing', function () {
    $account = SocialAccount::factory()->bluesky()->create();
    InboxSyncState::query()->delete();

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->failed(new RuntimeException('Timed out.'));

    expect(InboxSyncState::query()->exists())->toBeFalse();

    $state = InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->failed(null);

    expect($state->fresh()->consecutive_failures)->toBe(0)
        ->and($state->fresh()->last_error)->toBeNull();
});

test('a backfill that failed after reading some pages keeps them, counts the failure and stays unfinished', function () {
    Queue::fake([SyncInboxAccount::class]);
    $account = SocialAccount::factory()->bluesky()->create();
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root1']);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->once()->andReturn(new InboxSyncRead(
            [inboxIncoming('at://fan/c1')],
            'page-2',
            failure: new PlatformUnavailableException('Page two failed.'),
        ));

    (new SyncInboxAccount($account->id, ConversationKind::Comment, backfill: true))->handle();

    $state = InboxSyncState::query()->sole();
    expect(InboxMessage::query()->count())->toBe(1)
        ->and($state->cursor)->toBe('page-2')
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->last_error)->toBe('Page two failed.')
        ->and($state->backfilled_at)->toBeNull();
});

test('an analytics job spends the same host guard counter the inbox sync reads', function (string $platform) {
    $account = SocialAccount::factory()->{$platform}()->create();
    $job = new class($account)
    {
        public function __construct(private SocialAccount $account) {}

        public function analyticsRateLimits(): array
        {
            return AnalyticsRateLimits::for($this->account);
        }
    };
    $guard = AnalyticsRateLimits::sharedHostGuard($account);
    $before = RateLimiter::attempts($guard['key']);

    (new RateLimited(AnalyticsRateLimits::LIMITER))->handle($job, fn (): bool => true);

    expect(RateLimiter::attempts($guard['key']))->toBe($before + 1);
})->with(['bluesky', 'mastodon']);
