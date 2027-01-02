<?php

declare(strict_types=1);

use App\Actions\Inbox\MarkInboxThreadAnswered;
use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\ResolveInboxMessages;
use App\Actions\Inbox\RetryOutboundInboxMessage;
use App\Actions\Inbox\UnresolveInboxMessage;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\ReplyTarget\BlueskyReplyTarget;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Inbox\ResolveScope;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status as SocialAccountStatus;
use App\Events\InboxUpdated;
use App\Events\InboxWorkspaceUpdated;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\BlueskyPublishException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\TokenExpiredException;
use App\Http\Resources\Api\InboxMessageResource;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Drivers\ThreadsInboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Services\Social\BlueskyLexicon;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create();
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create();
    $this->user = $this->conversation->workspace->owner;
});

test('replying stores a sending message and queues it', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);

    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, '  thanks!  ');

    expect($reply->direction)->toBe(MessageDirection::Outbound)
        ->and($reply->body)->toBe('thanks!')
        ->and($reply->delivery_status)->toBe(DeliveryStatus::Sending)
        ->and($reply->parent_id)->toBe($this->comment->id)
        ->and($reply->sent_by_user_id)->toBe($this->user->id);
    Queue::assertPushed(SendOutboundInboxMessage::class);
});

test('a reply stores no picture and shows the channel\'s current one', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $account = $this->comment->socialAccount;
    $account->forceFill(['avatar_url' => 'social-accounts/me.jpg'])->save();

    $reply = ReplyToInboxMessage::execute($this->comment->fresh(), $this->user, 'thanks!');
    $avatar = fn (): ?string => data_get(InboxMessageResource::make($reply->fresh())->toArray(Request::create('/')), 'author.avatar_url');

    expect($reply->fresh()->author_avatar_path)->toBeNull()
        ->and($avatar())->toBe(Storage::url('social-accounts/me.jpg'));

    $account->forceFill(['avatar_url' => 'social-accounts/new.jpg'])->save();

    expect($avatar())->toBe(Storage::url('social-accounts/new.jpg'));
});

test('a reply the channel wrote on the network stores no picture either', function (): void {
    UpsertInboxMessage::execute($this->comment->socialAccount, new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::named($this->conversation->platform_conversation_id),
        platformMessageId: 'own-reply',
        platformParentId: $this->comment->platform_message_id,
        direction: MessageDirection::Outbound,
        authorPlatformId: 'me',
        authorName: 'Me',
        authorUsername: 'me',
        authorAvatarUrl: 'https://cdn.bsky.app/img/avatar/plain/did:plc:me/bafkreime@jpeg',
        body: 'Thanks',
        media: [],
        platformUrl: null,
        platformCreatedAt: inboxTime('11:00'),
    ));

    $reply = InboxMessage::query()->where('platform_message_id', 'own-reply')->sole();

    expect($reply->author_avatar_path)->toBeNull()
        ->and($reply->media_storage)->toBeNull()
        ->and(data_get(InboxMessageResource::make($reply)->toArray(request()), 'author.avatar_url'))->toBe($this->comment->socialAccount->avatar_url);
});

test('an empty or too long reply is refused', function (string $text): void {
    ReplyToInboxMessage::execute($this->comment, $this->user, $text);
})->with([' ', str_repeat('a', 301)])->throws(ValidationException::class);

test('a sent reply gets its id and answers the comment', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->once()
        ->andReturn(new SentMessage('at://me/r1', 'https://bsky.app/r1', CarbonImmutable::now(), new BlueskyReplyTarget('c')));

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($reply->fresh()->platform_message_id)->toBe('at://me/r1')
        ->and($reply->fresh()->reply_target)->toEqual(new BlueskyReplyTarget('c'))
        ->and($this->comment->fresh()->answered_at)->not->toBeNull()
        ->and($this->conversation->fresh()->open_count)->toBe(0);
});

test('an echo that lands first is merged into one message', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $echo = InboxMessage::factory()->for($this->conversation, 'conversation')->outbound()->create([
        'platform_message_id' => 'at://me/r1',
        'platform_message_hash' => PlatformIdHash::hash('at://me/r1'),
    ]);
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andReturn(new SentMessage('at://me/r1', null, CarbonImmutable::now()));

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count())->toBe(1)
        ->and($echo->fresh()->sent_by_user_id)->toBe($this->user->id);
});

test('an echo inserted while the reply is being saved is merged', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andReturn(new SentMessage('at://me/r2', null, CarbonImmutable::now()));
    $conversation = $this->conversation;
    $inserted = false;
    DB::listen(function (QueryExecuted $query) use ($conversation, &$inserted): void {
        if ($inserted || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, 'platform_message_hash')) {
            return;
        }

        $inserted = true;
        InboxMessage::factory()->for($conversation, 'conversation')->outbound()->create([
            'platform_message_id' => 'at://me/r2',
            'platform_message_hash' => PlatformIdHash::hash('at://me/r2'),
            'parent_id' => $this->comment->id,
            'root_id' => $this->comment->id,
            'platform_created_at' => now(),
        ]);
    });

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    $outbound = InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->get();

    expect($inserted)->toBeTrue()
        ->and($outbound)->toHaveCount(1)
        ->and($outbound->first()->sent_by_user_id)->toBe($this->user->id)
        ->and($this->comment->fresh()->answered_at)->not->toBeNull()
        ->and($this->conversation->fresh()->open_count)->toBe(0);
});

test('a failed reply is marked failed with a readable error', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andThrow(new RuntimeException('boom'));

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($this->comment->fresh()->answered_at)->toBeNull();
});

test('resolving resolves nothing on a network whose inbox is disabled', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->conversation->workspace_id])->id]);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create();
    enableInboxOnlyFor(Platform::Mastodon);

    expect(ResolveInboxMessages::conversation($this->user, $conversation))->toBe(0)
        ->and($comment->fresh()->resolved_at)->toBeNull();
});

test('resolving the conversation resolves its open messages and undo reopens one', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create();

    $count = ResolveInboxMessages::conversation($this->user, $this->conversation);

    expect($count)->toBe(2)->and($this->conversation->fresh()->open_count)->toBe(0);

    UnresolveInboxMessage::execute($this->comment->fresh());

    expect($this->conversation->fresh()->open_count)->toBe(1);
});

test('resolving older messages leaves recent ones open', function (): void {
    $this->comment->update(['platform_created_at' => now()->subMonths(2)]);
    $recent = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()->subDay()]);

    ResolveInboxMessages::older($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::every());

    expect($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($recent->fresh()->resolved_at)->toBeNull();
});

test('a member who needs approval cannot reply or resolve but can view', function (): void {
    $member = workspaceMember($this->conversation->workspace, 'approval');

    expect($member->can('view', $this->conversation))->toBeTrue()
        ->and($member->can('reply', $this->comment))->toBeFalse()
        ->and($member->can('resolve', $this->comment))->toBeFalse();
});

test('an outsider cannot view, reply or resolve', function (): void {
    $outsider = workspaceOutsider($this->conversation->workspace);

    expect($outsider->can('view', $this->conversation))->toBeFalse()
        ->and($outsider->can('reply', $this->comment))->toBeFalse();
});

test('a member who publishes directly can reply and resolve', function (): void {
    $member = workspaceMember($this->conversation->workspace);

    expect($member->can('reply', $this->comment))->toBeTrue()
        ->and($member->can('resolve', $this->comment))->toBeTrue();
});

test('retrying a failed reply sends the same row again', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => DeliveryError::Failed,
    ]);

    $retried = RetryOutboundInboxMessage::execute($failed, $this->user);

    expect($retried->id)->toBe($failed->id)
        ->and($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Sending)
        ->and($failed->fresh()->delivery_error)->toBeNull()
        ->and(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count())->toBe(1);
    Queue::assertPushed(SendOutboundInboxMessage::class, fn (SendOutboundInboxMessage $job) => $job->messageId === $failed->id);
});

test('only a failed reply can be retried', function (string $state): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $message = match ($state) {
        'inbound' => $this->comment,
        'sending' => InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id, 'delivery_status' => DeliveryStatus::Sending]),
        'sent' => InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id]),
    };

    expect(fn () => RetryOutboundInboxMessage::execute($message, $this->user))->toThrow(ValidationException::class);
    Queue::assertNothingPushed();
})->with(['inbound', 'sending', 'sent']);

test('a reply job that dies while sending marks the reply failed', function (): void {
    Event::fake([InboxUpdated::class]);
    $reply = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Sending,
    ]);

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->failed(new RuntimeException('timed out'));

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed);
    Event::assertDispatched(InboxUpdated::class);
});

test('a reply job that fails after sending leaves the sent reply alone', function (): void {
    $reply = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id]);

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->failed(new RuntimeException('late'));

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($reply->fresh()->delivery_error)->toBeNull();
});

test('the reply job outlives the network budget and the inbox supervisor outlives the job', function (): void {
    expect((new SendOutboundInboxMessage('id', OutboundMessageKind::Reply))->timeout)->toBeGreaterThanOrEqual(150)
        ->and(config('horizon.defaults.inbox.timeout'))->toBeGreaterThan((new SendOutboundInboxMessage('id', OutboundMessageKind::Reply))->timeout);
});

test('a failed reply error is shown in the viewer locale', function (): void {
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => DeliveryError::Failed,
    ]);

    app()->setLocale('pt-BR');
    $payload = InboxMessageResource::make($failed->fresh())->resolve();

    expect($payload['delivery_error'])->toBe(__('inbox.errors.delivery_failed', ['network' => 'Bluesky'], 'pt-BR'))
        ->and($payload['delivery_error'])->not->toBe(__('inbox.errors.delivery_failed', ['network' => 'Bluesky'], 'en'));
});

test('resolving a thread resolves the comment and its open replies', function (): void {
    $ours = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id, 'root_id' => $this->comment->id]);
    $nested = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['parent_id' => $ours->id, 'root_id' => $this->comment->id]);
    $other = InboxMessage::factory()->for($this->conversation, 'conversation')->create();

    $count = ResolveInboxMessages::thread($this->user, $this->comment);

    expect($count)->toBe(2)
        ->and($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($nested->fresh()->resolved_at)->not->toBeNull()
        ->and($other->fresh()->resolved_at)->toBeNull()
        ->and($this->conversation->fresh()->open_count)->toBe(1);

    UnresolveInboxMessage::execute($this->comment->fresh());

    expect($nested->fresh()->resolved_at)->toBeNull()
        ->and($this->comment->fresh()->resolved_at)->toBeNull()
        ->and($this->conversation->fresh()->open_count)->toBe(3);
});

test('resolving a thread from one of its replies resolves the whole tree', function (): void {
    $nested = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id, 'root_id' => $this->comment->id]);

    ResolveInboxMessages::thread($this->user, $nested);

    expect($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($nested->fresh()->resolved_at)->not->toBeNull();
});

test('resolving older messages respects the channel', function (): void {
    $this->comment->update(['platform_created_at' => now()->subMonths(2)]);
    $elsewhere = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(2)]);
    $elsewhere->conversation->update(['workspace_id' => $this->conversation->workspace_id]);
    $elsewhere->socialAccount->update(['workspace_id' => $this->conversation->workspace_id]);

    ResolveInboxMessages::older($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::only([$this->conversation->social_account_id]));

    expect($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($elsewhere->fresh()->resolved_at)->toBeNull();
});

test('a bulk resolve broadcasts once for the workspace', function (): void {
    Event::fake([InboxUpdated::class, InboxWorkspaceUpdated::class]);
    $second = InboxConversation::factory()->create(['workspace_id' => $this->conversation->workspace_id, 'social_account_id' => $this->conversation->social_account_id]);
    InboxMessage::factory()->for($second, 'conversation')->create();

    ResolveInboxMessages::all($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::every());

    Event::assertNotDispatched(InboxUpdated::class);
    Event::assertDispatchedTimes(InboxWorkspaceUpdated::class, 1);
    Event::assertDispatched(InboxWorkspaceUpdated::class, fn (InboxWorkspaceUpdated $event): bool => $event->workspaceId === $this->conversation->workspace_id);
});

test('resolving recounts under a lock inside a transaction', function (): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = [DB::transactionLevel(), $query->sql];
    });

    ResolveInboxMessages::conversation($this->user, $this->conversation);

    $locked = collect($statements)->first(fn (array $statement): bool => str_contains(strtolower($statement[1]), 'for update') || str_contains(strtolower($statement[1]), 'for share'));
    $updates = collect($statements)->filter(fn (array $statement): bool => str_starts_with(strtolower($statement[1]), 'update'));

    expect($locked)->not->toBeNull()
        ->and($updates->every(fn (array $statement): bool => $statement[0] > 0))->toBeTrue();
});

test('a reply is refused for a parent that cannot be answered', function (string $state): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $parent = match ($state) {
        'outbound' => InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create(['parent_id' => $this->comment->id]),
        'removed' => InboxMessage::factory()->for($this->conversation, 'conversation')->create(['removed_at' => now()]),
        'unsent' => InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_message_id' => null, 'platform_message_hash' => null]),
    };

    expect(fn () => ReplyToInboxMessage::execute($parent, $this->user, 'hi'))->toThrow(ValidationException::class);
    Queue::assertNothingPushed();
})->with(['outbound', 'removed', 'unsent']);

test('a reply from the inbox is sent through the network driver and its echo merges into the same row', function (string $state, array $attributes, string $subjectId, string $commentId, Closure $fakeReply, string $sentId, Closure $echo): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->{$state}()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, ...$attributes]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => $subjectId]);
    $comment = UpsertInboxMessage::execute($account, new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::channelPost($subjectId, 'Our post', [], 'https://example.com/post', null, $subjectId),
        platformMessageId: $commentId,
        platformParentId: null,
        direction: MessageDirection::Inbound,
        authorPlatformId: 'fan-1',
        authorName: 'Fan',
        authorUsername: 'fan',
        authorAvatarUrl: null,
        body: 'Nice post',
        media: [],
        platformUrl: null,
        platformCreatedAt: CarbonImmutable::now()->subHour(),
        meta: ['object' => $subjectId],
    ));
    $fakeReply();

    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');
    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    $reply->refresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($reply->platform_message_id)->toBe($sentId)
        ->and($comment->fresh()->answered_at)->not->toBeNull()
        ->and($comment->conversation->fresh()->open_count)->toBe(0);

    UpsertInboxMessages::execute($account, $echo($account)->messages);

    $outbound = InboxMessage::query()->where('social_account_id', $account->id)->where('direction', MessageDirection::Outbound)->sole();

    expect($outbound->id)->toBe($reply->id)
        ->and($outbound->sent_by_user_id)->toBe($this->user->id);
})->with([
    'instagram' => [
        'instagram',
        ['platform_user_id' => 'app-scoped-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30), 'meta' => ['ig_user_id' => '1784']],
        'media-1',
        'c1',
        fn () => Http::fake([config('trypost.platforms.instagram.graph_api').'/c1/replies' => Http::response(['id' => 'c9'])]),
        'c9',
        fn (SocialAccount $account) => app(InboxDrivers::class)->forAccount($account)->webhookEvents($account, ['id' => 'c9', 'parent_id' => 'c1', 'text' => 'Thanks!', 'from' => ['id' => '1784', 'username' => 'brand'], 'media' => ['id' => 'media-1']], now()->getTimestamp()),
    ],
    'instagram via facebook' => [
        'instagramFacebook',
        ['platform_user_id' => '1784', 'token_expires_at' => null],
        'media-1',
        'c1',
        fn () => Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/c1/replies' => Http::response(['id' => 'c9'])]),
        'c9',
        fn (SocialAccount $account) => app(InboxDrivers::class)->forAccount($account)->webhookEvents($account, ['id' => 'c9', 'parent_id' => 'c1', 'text' => 'Thanks!', 'from' => ['id' => '1784', 'username' => 'brand'], 'media' => ['id' => 'media-1']], now()->getTimestamp()),
    ],
    'facebook' => [
        'facebook',
        ['platform_user_id' => 'page-1', 'token_expires_at' => null],
        'page-1_post-1',
        'post-1_c1',
        fn () => Http::fake([config('trypost.platforms.facebook.graph_api').'/post-1_c1/comments' => Http::response(['id' => 'post-1_c9'])]),
        'post-1_c9',
        fn (SocialAccount $account) => app(FacebookInboxDriver::class)->webhookEvents($account, ['item' => 'comment', 'verb' => 'add', 'comment_id' => 'post-1_c9', 'parent_id' => 'post-1_c1', 'post_id' => 'page-1_post-1', 'from' => ['id' => 'page-1', 'name' => 'Acme'], 'message' => 'Thanks!', 'created_time' => now()->getTimestamp()]),
    ],
    'threads' => [
        'threads',
        ['platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)],
        'root-1',
        'reply-1',
        function (): void {
            $graph = config('trypost.platforms.threads.graph_api');
            Http::fake([
                "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
                "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
                "{$graph}/container-1*" => Http::response(['status' => 'FINISHED']),
                "{$graph}/threads-user-1/threads_publish" => Http::response(['id' => 'reply-9']),
                "{$graph}/reply-9*" => Http::response(['permalink' => 'https://www.threads.net/@brand/post/x']),
            ]);
        },
        'reply-9',
        fn (SocialAccount $account) => app(ThreadsInboxDriver::class)->webhookEvents($account, ['id' => 'reply-9', 'username' => 'brand', 'text' => 'Thanks!', 'replied_to' => ['id' => 'reply-1'], 'root_post' => ['id' => 'root-1', 'owner_id' => 'threads-user-1'], 'timestamp' => now()->toIso8601String()]),
    ],
]);

test('replies and direct messages go out on their own queue, read before the polls', function (): void {
    expect((new SendOutboundInboxMessage('message-id', OutboundMessageKind::Reply))->queue)->toBe('inbox-outbound')
        ->and(config('horizon.defaults.inbox.queue'))->toBe(['inbox-outbound', 'inbox']);
});

test('a failed reply is reported with its access token redacted', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andThrow(new RuntimeException('GET https://x.test/?access_token=secret-token failed'));

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => ! str_contains($exception->getMessage(), 'secret-token')
        && str_contains($exception->getMessage(), '[REDACTED]'));
    Exceptions::assertNotReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), 'secret-token'));
});

test('resolving all or older messages never touches another workspace', function (ResolveScope $scope): void {
    $this->comment->update(['platform_created_at' => now()->subMonths(2)]);
    $foreign = InboxMessage::factory()->create(['platform_created_at' => now()->subMonths(2)]);
    RecountInboxConversation::execute($foreign->conversation);

    match ($scope) {
        ResolveScope::All => ResolveInboxMessages::all($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::every()),
        ResolveScope::Older => ResolveInboxMessages::older($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::every()),
    };

    expect($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($foreign->fresh()->resolved_at)->toBeNull()
        ->and($foreign->conversation->fresh()->open_count)->toBe(1);
})->with([ResolveScope::All, ResolveScope::Older]);

test('a message arriving while a bulk resolve runs stays open and counted', function (): void {
    $late = null;
    DB::listen(function (QueryExecuted $query) use (&$late): void {
        if ($late === null && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'inbox_messages')) {
            $late = false;
            $conversation = InboxConversation::factory()->create(['workspace_id' => $this->conversation->workspace_id, 'social_account_id' => $this->conversation->social_account_id]);
            $late = InboxMessage::factory()->for($conversation, 'conversation')->create();
            RecountInboxConversation::execute($conversation);
        }
    });

    ResolveInboxMessages::all($this->conversation->workspace, $this->user, InboxTab::DEFAULT, ChannelSelection::every());

    expect($this->comment->fresh()->resolved_at)->not->toBeNull()
        ->and($late->fresh()->resolved_at)->toBeNull()
        ->and($late->conversation->fresh()->open_count)->toBe(1);
});

test('a reply removed on the network answers nothing', function (): void {
    $removed = InboxMessage::factory()->for($this->conversation, 'conversation')->outbound()->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'platform_created_at' => now(),
        'removed_at' => now(),
    ]);

    MarkInboxThreadAnswered::execute($removed);

    expect($this->comment->fresh()->answered_at)->toBeNull();
});

function createInstagramInboxReply(object $test): InboxMessage
{
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create([
        'workspace_id' => $test->conversation->workspace_id,
        'platform_user_id' => 'app-scoped-1',
        'username' => 'brand',
        'token_expires_at' => now()->addDays(30),
        'meta' => ['ig_user_id' => '1784'],
    ]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'media-1']);
    $comment = UpsertInboxMessage::execute($account, new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::channelPost('media-1', 'Our post', [], 'https://example.com/post', null, 'media-1'),
        platformMessageId: 'c1',
        platformParentId: null,
        direction: MessageDirection::Inbound,
        authorPlatformId: 'fan-1',
        authorName: 'Fan',
        authorUsername: 'fan',
        authorAvatarUrl: null,
        body: 'Nice post',
        media: [],
        platformUrl: null,
        platformCreatedAt: CarbonImmutable::now()->subHour(),
    ));

    return ReplyToInboxMessage::execute($comment, $test->user, 'Thanks!');
}

function neverSentConnectionException(): ConnectionException
{
    $previous = new ConnectException('cURL error 7', new GuzzleRequest('POST', config('trypost.platforms.instagram.graph_api').'/c1/replies'), null, ['errno' => CURLE_COULDNT_CONNECT]);

    return new ConnectionException($previous->getMessage(), 0, $previous);
}

test('a reply the network may have received is unconfirmed and never offered again', function (Closure $answer): void {
    $reply = createInstagramInboxReply($this);
    Http::fake([config('trypost.platforms.instagram.graph_api').'/c1/replies' => $answer]);

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    $reply->refresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($reply->delivery_attempted_at)->not->toBeNull()
        ->and($reply->canRetry())->toBeFalse();
})->with([
    'no answer' => [fn () => fn () => throw new ConnectionException('Operation timed out')],
    'a server error' => [fn () => fn () => Http::response(['error' => ['message' => 'Oops']], 500)],
    'a request timeout' => [fn () => fn () => Http::response([], 408)],
    'a success without an id' => [fn () => fn () => Http::response([])],
]);

test('a reply the network refused or never received can be tried again', function (Closure $answer): void {
    $reply = createInstagramInboxReply($this);
    Http::fake([config('trypost.platforms.instagram.graph_api').'/c1/replies' => $answer]);

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    $reply->refresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->not->toBe(DeliveryError::Unconfirmed)
        ->and($reply->canRetry())->toBeTrue();
})->with([
    'a refusal' => [fn () => fn () => Http::response(['error' => ['code' => 100, 'message' => 'Invalid parameter']], 400)],
    'never sent' => [fn () => fn () => throw neverSentConnectionException()],
]);

test('a reply the network took but TryPost could not store is unconfirmed', function (): void {
    $reply = createInstagramInboxReply($this);
    Http::fake([config('trypost.platforms.instagram.graph_api').'/c1/replies' => Http::response(['id' => 'c9'])]);
    $failed = false;
    InboxMessage::updating(function (InboxMessage $message) use (&$failed): void {
        if (! $failed && $message->delivery_status === DeliveryStatus::Sent) {
            $failed = true;

            throw new RuntimeException('Storing failed.');
        }
    });

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($reply->fresh()->canRetry())->toBeFalse();
});

test('a Threads reply whose publish gets no answer is unconfirmed', function (): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
        "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/threads-user-1/threads_publish" => Http::response(['error' => ['message' => 'Oops']], 500),
    ]);
    $comment = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id]), 'conversation')->create(['platform_message_id' => 'reply-1']);
    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($reply->fresh()->canRetry())->toBeFalse();
});

test('a queued reply is not sent once its account loses the inbox', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    defineInboxFlag(false);
    $this->mock(BlueskyInboxDriver::class)->shouldNotReceive('reply');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed);
});

test('a reply the network cannot take for now fails without being reported', function (Closure $exception): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andThrow($exception());

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->canRetry())->toBeTrue();
    Exceptions::assertNothingReported();
})->with([
    'unavailable' => [fn () => new PlatformUnavailableException('Bluesky is down.')],
    'rate limited' => [fn () => new BlueskyPublishException('Slow down.', ErrorCategory::RateLimit)],
]);

test('a reply refused for an expired token marks the channel and is not reported', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andThrow(new TokenExpiredException('Session expired.'));

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($this->comment->socialAccount->fresh()->status)->toBe(SocialAccountStatus::TokenExpired);
    Exceptions::assertNothingReported();
});

test('a reply job for a message no longer sending does nothing', function (string $state): void {
    Event::fake([InboxUpdated::class]);
    $reply = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::from($state),
    ]);
    $this->mock(BlueskyInboxDriver::class)->shouldNotReceive('reply');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();
    (new SendOutboundInboxMessage((string) Str::uuid(), OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::from($state));
    Event::assertNotDispatched(InboxUpdated::class);
})->with([DeliveryStatus::Sent->value, DeliveryStatus::Failed->value]);

test('a reply whose channel or comment is gone fails quietly', function (string $gone): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldNotReceive('reply');
    match ($gone) {
        'channel' => $this->comment->socialAccount->forceFill(['platform' => Platform::Pinterest])->save(),
        'comment' => $this->comment->delete(),
    };

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed);
    Exceptions::assertNothingReported();
})->with(['channel', 'comment']);

test('a duplicate id with no echo to merge leaves the reply failed', function (): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');
    $this->mock(BlueskyInboxDriver::class)->shouldReceive('reply')->andReturn(new SentMessage('at://me/r3', null, CarbonImmutable::now()));
    InboxMessage::updating(function (InboxMessage $message): void {
        if ($message->delivery_status === DeliveryStatus::Sent) {
            throw new UniqueConstraintViolationException('pgsql', 'update', [], new RuntimeException('duplicate key'));
        }
    });

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count())->toBe(1);
    Exceptions::assertReported(UniqueConstraintViolationException::class);
});

test('a Threads reply that may have gone out is unconfirmed whatever stopped it', function (array $container, Closure $publish): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
        "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1*" => Http::response($container),
        "{$graph}/threads-user-1/threads_publish" => $publish,
    ]);
    $comment = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id]), 'conversation')->create(['platform_message_id' => 'reply-1']);
    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($reply->fresh()->canRetry())->toBeFalse();
})->with([
    'the publish gets no answer' => [['status' => 'FINISHED'], fn () => throw new ConnectionException('Operation timed out')],
    'the publish succeeds without an id' => [['status' => 'FINISHED'], fn () => Http::response([])],
    'Threads answers the publish with a server error' => [['status' => 'FINISHED'], fn () => Http::response(['error' => ['message' => 'Unknown error', 'code' => 2]], 500)],
]);

test('a Threads reply the network refuses can be tried again', function (): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
        "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/threads-user-1/threads_publish" => Http::response(['error' => ['message' => 'Invalid parameter', 'type' => 'OAuthException', 'code' => 100]], 400),
    ]);
    $comment = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id]), 'conversation')->create(['platform_message_id' => 'reply-1']);
    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->canRetry())->toBeTrue();
});

test('a Threads reply whose container fails before it is published can be sent again', function (Closure $container): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
        "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1*" => $container,
        "{$graph}/threads-user-1/threads_publish" => Http::response(['id' => 'reply-9']),
    ]);
    $comment = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id]), 'conversation')->create(['platform_message_id' => 'reply-1']);
    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->canRetry())->toBeTrue();
    Http::assertNotSent(fn (HttpClientRequest $request) => Str::endsWith($request->url(), '/threads_publish'));
})->with([
    'the container fails processing' => [fn () => Http::response(['status' => 'ERROR', 'error_message' => 'Unknown'])],
    'the container expires' => [fn () => Http::response(['status' => 'EXPIRED'])],
    'Threads no longer has the container' => [fn () => Http::response(['error' => ['message' => 'Media not found', 'code' => 24, 'error_subcode' => 4279009]], 400)],
]);

test('a Bluesky reply ends unconfirmed when its record may exist and retryable when Bluesky refuses it', function (Closure $createRecord, DeliveryError $error, bool $retryable): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $account = $this->conversation->socialAccount;
    $account->update(['token_expires_at' => now()->addDay()]);
    Http::fake(["{$account->bluesky_service}/xrpc/".BlueskyLexicon::CREATE_RECORD => $createRecord]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe($error)
        ->and($reply->fresh()->canRetry())->toBe($retryable);
})->with([
    'the request times out' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out'), DeliveryError::Unconfirmed, false],
    'Bluesky answers 502' => [fn () => Http::response(['error' => 'UpstreamFailure'], 502), DeliveryError::Unconfirmed, false],
    'Bluesky refuses the record' => [fn () => Http::response(['error' => 'InvalidRequest', 'message' => 'Record/text must not be longer than 300 graphemes'], 400), DeliveryError::Failed, true],
]);

test('a reply whose token refresh fails before it is sent can be tried again', function (Closure $refresh): void {
    Queue::fake([SendOutboundInboxMessage::class]);
    $account = $this->conversation->socialAccount;
    $account->update(['token_expires_at' => now()->subMinute()]);
    Http::fake([
        "{$account->bluesky_service}/xrpc/".BlueskyLexicon::REFRESH_SESSION => $refresh,
        "{$account->bluesky_service}/xrpc/".BlueskyLexicon::CREATE_RECORD => Http::response(['uri' => 'at://did:plc:brand/app.bsky.feed.post/9', 'cid' => 'cid9']),
    ]);
    $reply = ReplyToInboxMessage::execute($this->comment, $this->user, 'thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->delivery_attempted_at)->toBeNull()
        ->and($reply->fresh()->canRetry())->toBeTrue();
    Http::assertNotSent(fn (HttpClientRequest $request): bool => Str::endsWith($request->url(), BlueskyLexicon::CREATE_RECORD));
})->with([
    'Bluesky answers 502' => [fn () => Http::response(['error' => 'UpstreamFailure'], 502)],
    'the request times out' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
]);

test('a Threads reply whose attempted mark cannot be saved sends nothing and can be tried again', function (): void {
    Sleep::fake();
    Queue::fake([SendOutboundInboxMessage::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/threads-user-1/threads_publishing_limit*" => Http::response(['data' => [['reply_quota_usage' => 1, 'reply_config' => ['quota_total' => 1000]]]]),
        "{$graph}/threads-user-1/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/threads-user-1/threads_publish" => Http::response(['id' => 'reply-9']),
    ]);
    $comment = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id]), 'conversation')->create(['platform_message_id' => 'reply-1']);
    $reply = ReplyToInboxMessage::execute($comment, $this->user, 'Thanks!');
    InboxMessage::saving(function (InboxMessage $message): void {
        if ($message->delivery_status === DeliveryStatus::Sending && $message->isDirty('delivery_attempted_at')) {
            throw new RuntimeException('Saving the attempt failed.');
        }
    });

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->delivery_attempted_at)->toBeNull()
        ->and($reply->fresh()->canRetry())->toBeTrue();
    Http::assertNotSent(fn (HttpClientRequest $request): bool => $request->method() === 'POST');
});
