<?php

declare(strict_types=1);

use App\Dto\Inbox\InboxSyncRead;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Enums\SocialAccount\Status;
use App\Enums\SocialAccount\Status as SocialAccountStatus;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\BlueskyPublishException;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    setInboxNetworksEnabled(true);
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    Exceptions::fake();
    $this->graph = config('trypost.platforms.facebook.graph_api');
});

function facebookInboxChannel(): SocialAccount
{
    return SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
}

function failCommentSync(SocialAccount $account, array $error, int $status = 403): InboxSyncState
{
    Http::fake(['*' => Http::response(['error' => $error], $status)]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    return InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', ConversationKind::Comment)->sole();
}

test('a Meta permission error is a permission sync error, read by its code', function (array $error) {
    $state = failCommentSync(facebookInboxChannel(), $error);

    expect($state->sync_error)->toBe(SyncError::PermissionMissing)
        ->and($state->syncError())->toBe(SyncError::PermissionMissing)
        ->and($state->consecutive_failures)->toBe(1);
})->with([
    'api permission denied' => [['message' => '(#10) Requires pages_read_user_content', 'type' => 'OAuthException', 'code' => 10]],
    'api permission range' => [['message' => '(#200) Missing permission', 'type' => 'OAuthException', 'code' => 200]],
    'end of the range' => [['message' => '(#299) Missing permission', 'type' => 'OAuthException', 'code' => 299]],
]);

test('a Meta permission error while reading comments is read by its code', function () {
    $account = facebookInboxChannel();
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [['id' => 'page-1_post-1', 'created_time' => now()->subDay()->toIso8601String()]]]),
        "{$this->graph}/page-1_post-1/comments*" => Http::response(['error' => ['message' => '(#10) Requires pages_read_user_content', 'type' => 'OAuthException', 'code' => 10]], 400),
    ]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(InboxSyncState::query()->where('social_account_id', $account->id)->sole()->syncError())->toBe(SyncError::PermissionMissing);
});

dataset('meta comment channels', [
    'facebook' => [fn (): SocialAccount => facebookInboxChannel()],
    'instagram' => [fn (): SocialAccount => SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['token_expires_at' => null])],
    'instagram via facebook' => [fn (): SocialAccount => SocialAccount::factory()->instagramFacebook()->withInboxCommentScopes()->create(['token_expires_at' => null])],
    'threads' => [fn (): SocialAccount => SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['token_expires_at' => null])],
]);

test('a publications list refusing the token marks the channel expired and counts no sync failure', function (Closure $channel) {
    $account = $channel();

    failCommentSync($account, ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190], 400);

    expect($account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(InboxSyncState::query()->where('social_account_id', $account->id)->value('consecutive_failures'))->toBe(0);
    Exceptions::assertNotReported(AnalyticsCollectionException::class);
})->with('meta comment channels');

test('a publications list that is rate limited or down defers the sync as a passing failure', function (Closure $channel, array $error, int $status) {
    $account = $channel();

    $state = failCommentSync($account, $error, $status);

    expect($account->fresh()->status)->toBe(Status::Connected)
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->sync_error)->toBeNull()
        ->and($state->next_sync_at->isFuture())->toBeTrue();
    Exceptions::assertNotReported(AnalyticsCollectionException::class);
})->with('meta comment channels')->with([
    'app rate limit' => [['message' => '(#4) Application request limit reached', 'type' => 'OAuthException', 'code' => 4], 400],
    'business use case limit' => [['message' => '(#80001) There have been too many calls to this Page account', 'type' => 'OAuthException', 'code' => 80001], 400],
    'too many requests' => [[], 429],
    'server error' => [['message' => 'An unexpected error has occurred', 'type' => 'OAuthException', 'code' => 2], 500],
]);

test('an error whose text speaks of permissions is not a permission error without the code', function () {
    $state = failCommentSync(facebookInboxChannel(), ['message' => 'Missing permission to read this object', 'type' => 'GraphMethodException', 'code' => 100], 400);

    expect($state->sync_error)->toBeNull()
        ->and($state->syncError())->toBeNull();
});

test('a permission error on a network outside Meta is not read as one', function () {
    $account = SocialAccount::factory()->bluesky()->create();
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment])
        ->shouldReceive('poll')->andThrow(new BlueskyPublishException(
            userMessage: 'no', category: ErrorCategory::Unknown, rawResponse: json_encode(['error' => ['code' => 10]]),
        ));

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect(InboxSyncState::query()->sole()->syncError())->toBeNull();
});

test('three failures in a row read as failing and a good sync clears every error', function () {
    $account = SocialAccount::factory()->bluesky()->create();
    $driver = $this->mock(BlueskyInboxDriver::class);
    $driver->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment]);
    $driver->shouldReceive('poll')->times(3)->andThrow(new PlatformUnavailableException('down'));

    foreach (range(1, 3) as $attempt) {
        (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

        expect(InboxSyncState::query()->sole()->syncError())->toBe($attempt < 3 ? null : SyncError::Failing);
    }

    $driver->shouldReceive('poll')->once()->andReturn(InboxSyncRead::caughtUp([], 'c'));
    InboxSyncState::query()->sole()->forceFill(['sync_error' => SyncError::PermissionMissing])->save();

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect($state->syncError())->toBeNull()
        ->and($state->sync_error)->toBeNull()
        ->and($state->last_synced_at)->not->toBeNull();
});

test('an Instagram inbox poll Graph refuses as a missing object keeps Graph\'s message as last_error', function () {
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create([
        'platform_user_id' => 'app-scoped-1',
        'meta' => ['ig_user_id' => 'ig-me'],
        'token_expires_at' => null,
    ]);
    $ig = config('trypost.platforms.instagram.graph_api');
    $gone = Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400);

    Http::fake([
        "{$ig}/me/conversations*" => Http::response(['data' => [
            ['id' => 'conv-gone', 'updated_time' => inboxTime('11:30')->format('Y-m-d\TH:i:sO')],
        ]]),
        "{$ig}/me?*" => $gone,
        "{$ig}/conv-gone*" => $gone,
    ]);

    (new SyncInboxAccount($account->id, ConversationKind::DirectMessage))->handle();

    expect(InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', ConversationKind::DirectMessage)->sole()->last_error)
        ->toBe('Object does not exist');
});

test('messages turned off by the account owner read as messages unavailable', function () {
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/*' => Http::response(['error' => [
        'message' => '(#200) The account owner has disabled access to instagram direct messages.',
        'type' => 'OAuthException', 'code' => 200, 'error_subcode' => 2534041,
    ]], 403)]);
    $account = SocialAccount::factory()->instagramFacebook()->withDirectMessageScopes()->create(['token_expires_at' => null]);

    (new SyncInboxAccount($account->id, ConversationKind::DirectMessage))->handle();

    expect(InboxSyncState::query()->where('social_account_id', $account->id)->sole()->syncError())->toBe(SyncError::MessagesUnavailable);
});

test('the inbox page gives every channel the sync state of each kind it syncs', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->facebook()->withDirectMessageScopes()->create(['workspace_id' => $workspace->id, 'token_expires_at' => null]);
    InboxSyncState::query()->updateOrCreate(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment], ['consecutive_failures' => 3, 'last_synced_at' => inboxTime('10:00')]);
    InboxSyncState::query()->updateOrCreate(['social_account_id' => $account->id, 'kind' => ConversationKind::DirectMessage], ['sync_error' => SyncError::MessagesUnavailable, 'consecutive_failures' => 0, 'last_synced_at' => null]);
    InboxSyncState::query()->updateOrCreate(['social_account_id' => $account->id, 'kind' => ConversationKind::Mention], ['sync_error' => SyncError::PermissionMissing, 'consecutive_failures' => 1, 'last_synced_at' => inboxTime('09:00')]);

    $this->actingAs($user->fresh())->get(route('app.inbox.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('inboxChannels.0.id', $account->id)
            ->where('inboxChannels.0.sync_states', [
                ['kind' => 'comment', 'sync_error' => 'failing', 'last_synced_at' => inboxTime('10:00')->toIso8601String()],
                ['kind' => 'mention', 'sync_error' => 'permission_missing', 'last_synced_at' => inboxTime('09:00')->toIso8601String()],
                ['kind' => 'direct_message', 'sync_error' => 'messages_unavailable', 'last_synced_at' => null],
            ]));
});

test('a Bluesky read refused for a dead session expires the channel and keeps the cursor', function () {
    Http::fake([
        config('trypost.platforms.bluesky.public_appview').'/*' => Http::response([]),
        config('trypost.platforms.bluesky.default_service').'/xrpc/*' => Http::response(['error' => 'ExpiredToken', 'message' => 'Token has expired'], 400),
    ]);
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:me', 'token_expires_at' => null]);
    $cursor = (string) json_encode(['notifications' => inboxWatermarkCursor(inboxDay(-1)), 'records' => inboxWatermarkCursor(inboxDay(-1))]);
    InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'cursor' => $cursor]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    expect($account->fresh()->status)->toBe(SocialAccountStatus::TokenExpired)
        ->and(InboxSyncState::query()->sole()->cursor)->toBe($cursor)
        ->and(InboxMessage::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
});

test('a Bluesky rate limit waits for its reset without being reported and keeps the cursor', function () {
    $this->freezeSecond();
    Http::fake([
        config('trypost.platforms.bluesky.public_appview').'/*' => Http::response([]),
        config('trypost.platforms.bluesky.default_service').'/xrpc/*' => Http::response(['error' => 'RateLimitExceeded'], 429, ['ratelimit-reset' => (string) now()->addHours(3)->getTimestamp()]),
    ]);
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:me', 'token_expires_at' => null]);
    $cursor = (string) json_encode(['notifications' => inboxWatermarkCursor(inboxDay(-1)), 'records' => inboxWatermarkCursor(inboxDay(-1))]);
    InboxSyncState::factory()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::Comment, 'cursor' => $cursor]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->sole();
    expect($state->cursor)->toBe($cursor)
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->next_sync_at->equalTo(now()->addHours(3)))->toBeTrue()
        ->and($account->fresh()->status)->toBe(SocialAccountStatus::Connected)
        ->and(InboxMessage::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
});

test('a post whose comments Graph refuses fails the whole comment sync and stores none of the comments read before it', function () {
    $account = facebookInboxChannel();
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [
            ['id' => 'page-1_post-2', 'created_time' => now()->subDay()->toIso8601String()],
            ['id' => 'page-1_post-1', 'created_time' => now()->subDays(2)->toIso8601String()],
        ]]),
        "{$this->graph}/page-1_post-2/comments*" => Http::response(['data' => [['id' => 'c2', 'message' => 'Hi', 'from' => ['id' => 'fan'], 'created_time' => now()->subHour()->toIso8601String()]]]),
        "{$this->graph}/page-1_post-1/comments*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request']], 400),
    ]);

    (new SyncInboxAccount($account->id, ConversationKind::Comment))->handle();

    $state = InboxSyncState::query()->where('social_account_id', $account->id)->sole();
    expect(InboxMessage::query()->exists())->toBeFalse()
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->syncError())->toBeNull();
});
