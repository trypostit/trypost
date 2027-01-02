<?php

declare(strict_types=1);

use App\Actions\Analytics\ResolveAnalyticsAccountKey;
use App\Actions\Inbox\DeleteChannelInbox;
use App\Actions\Inbox\ImportInboxConversationPost;
use App\Actions\Inbox\RemoveInboxMessages;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Analytics\FacebookMediaKey;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Post\Origin;
use App\Exceptions\Inbox\InboxPostUnavailableException;
use App\Jobs\Inbox\HandleMetaWebhook;
use App\Jobs\Inbox\ImportInboxPost;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class, ImportExternalPostMedia::class]);
    $this->ig = config('trypost.platforms.instagram.graph_api');
    $this->account = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create([
        'platform_user_id' => 'app-scoped-1',
        'username' => 'brand',
        'token_expires_at' => now()->addDays(30),
        'meta' => ['ig_user_id' => '17841400000000001'],
    ]);
});

function instagramCommentWebhook(array $value = [], int $time = 1760600000): array
{
    return [
        'object' => 'instagram',
        'entry' => [[
            'id' => '17841400000000001',
            'time' => $time,
            'changes' => [['field' => 'comments', 'value' => [
                'from' => ['id' => '17841499999999999', 'username' => 'fan.account'],
                'media' => ['id' => '18000000000000001', 'media_product_type' => 'FEED'],
                'id' => '17900000000000001',
                'text' => 'Love this!',
                ...$value,
            ]]],
        ]],
    ];
}

function fakeInstagramMediaRead(string $ig): void
{
    Http::fake(["{$ig}/18000000000000001*" => Http::response([
        'id' => '18000000000000001',
        'owner' => ['id' => '17841400000000001'],
        'caption' => 'Launch day',
        'media_type' => 'VIDEO',
        'media_product_type' => 'REELS',
        'permalink' => 'https://www.instagram.com/reel/abc/',
        'timestamp' => inboxTime('10:00', -2)->format('Y-m-d\TH:i:sO'),
    ])]);
}

function incomingCommentOnPost(string $id, string $postId = '18000000000000001', ?DiscoveredPublication $publication = null, ?CarbonImmutable $observedAt = null, string $body = 'Nice', bool $removed = false): IncomingMessage
{
    $subject = IncomingSubject::channelPostId($postId);

    if (filled($publication)) {
        $subject = IncomingSubject::channelPublication($publication);
    }

    return new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: $subject,
        platformMessageId: $id,
        platformParentId: null,
        direction: MessageDirection::Inbound,
        authorPlatformId: '999',
        authorName: 'fan',
        authorUsername: 'fan',
        authorAvatarUrl: null,
        body: $body,
        media: [],
        platformUrl: null,
        platformCreatedAt: inboxTime('10:00', -1),
        removed: $removed,
        observedAt: $observedAt,
    );
}

test('a polled comment on a post TryPost does not have imports the post it was listed with, then stores the comment under it', function (): void {
    Http::fake([
        "{$this->ig}/app-scoped-1/media*" => Http::response(['data' => [[
            'id' => '18000000000000001', 'caption' => 'Launch day', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.example/1.jpg',
            'permalink' => 'https://www.instagram.com/p/abc/', 'timestamp' => now()->subDays(2)->toIso8601String(),
        ]]]),
        "{$this->ig}/app-scoped-1/stories*" => Http::response(['data' => []]),
        "{$this->ig}/18000000000000001/comments*" => Http::response(['data' => [[
            'id' => 'c1', 'text' => 'Nice', 'timestamp' => now()->subDay()->toIso8601String(), 'from' => ['id' => '999', 'username' => 'fan'],
        ]]]),
    ]);

    (new SyncInboxAccount($this->account->id, ConversationKind::Comment, true))->handle();

    $post = Post::query()->sole();
    $message = InboxMessage::query()->sole();

    expect($post->origin)->toBe(Origin::Network)
        ->and($post->platform_post_id)->toBe('18000000000000001')
        ->and($post->content)->toBe('Launch day')
        ->and($message->conversation->post_id)->toBe($post->id)
        ->and($message->conversation->subject_text)->toBeNull()
        ->and(AnalyticsPublication::query()->sole()->post_id)->toBe($post->id)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->ig}/18000000000000001?"));
    Queue::assertPushed(ImportExternalPostMedia::class, fn (ImportExternalPostMedia $job): bool => $job->postId === $post->id);
});

test('a webhook comment on a post TryPost does not have reads that post once, imports it and stores the comment', function (): void {
    fakeInstagramMediaRead($this->ig);

    HandleMetaWebhook::dispatchSync(instagramCommentWebhook());

    $post = Post::query()->sole();

    expect(InboxMessage::query()->sole()->conversation->post_id)->toBe($post->id)
        ->and($post->content_type->value)->toBe('instagram_reel')
        ->and(InboxPendingMessage::query()->count())->toBe(0);
});

test('a comment waits instead of being stored while its post cannot be imported, and is tried again with backoff', function (): void {
    Http::fake(["{$this->ig}/18000000000000001*" => Http::sequence()
        ->push(['id' => '18000000000000001', 'owner' => ['id' => '17841400000000001']])
        ->push(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request.']], 400)]);
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);

    HandleMetaWebhook::dispatchSync(instagramCommentWebhook());

    expect(InboxMessage::query()->count())->toBe(0)
        ->and(InboxConversation::query()->count())->toBe(0)
        ->and(InboxPendingMessage::query()->sole()->platform_post_id)->toBe('18000000000000001');
    Queue::assertPushed(ImportInboxPost::class, fn (ImportInboxPost $job): bool => $job->platformPostId === '18000000000000001');

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(ImportInboxPost::BACKOFF[0]);
    expect(InboxPendingMessage::query()->count())->toBe(1)
        ->and(Post::query()->count())->toBe(0);
});

test('after its last attempt a post that never came drops its waiting comments and is reported once', function (): void {
    Exceptions::fake();
    Http::fake(["{$this->ig}/18000000000000001*" => Http::response(['error' => ['code' => 10, 'message' => 'no permission']], 403)]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->job->attempts = ImportInboxPost::MAX_ATTEMPTS;
    $job->handle();

    $job->assertNotReleased();
    expect(InboxPendingMessage::query()->count())->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0);
    Exceptions::assertReported(fn (InboxPostUnavailableException $exception): bool => str_contains($exception->getMessage(), 'Dropped 1 inbox comments'));
});

test('a comment stays waiting when storing it under its imported post fails', function (): void {
    fakeInstagramMediaRead($this->ig);
    InboxPendingMessage::factory()->create([
        'social_account_id' => $this->account->id,
        'platform_post_id' => '18000000000000001',
        'platform_post_hash' => PlatformIdHash::hash('18000000000000001'),
        'platform_message_hash' => PlatformIdHash::hash('c1'),
        'incoming_message' => incomingCommentOnPost('c1')->toArray(),
    ]);
    InboxMessage::creating(fn (): never => throw new RuntimeException('Storing failed.'));

    expect(fn () => (new ImportInboxPost($this->account->id, '18000000000000001'))->handle())->toThrow(RuntimeException::class, 'Storing failed.');

    expect(InboxPendingMessage::query()->count())->toBe(1)
        ->and(InboxMessage::query()->count())->toBe(0);
});

test('a newer delivery of a waiting comment the import takes meanwhile still waits with the newer text', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);
    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', observedAt: CarbonImmutable::now()->subMinute(), body: 'First')]);
    InboxPendingMessage::retrieved(function (InboxPendingMessage $pending): void {
        InboxPendingMessage::query()->whereKey($pending->getKey())->delete();
    });

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', observedAt: CarbonImmutable::now(), body: 'Edited')]);

    expect(InboxPendingMessage::query()->sole()->incomingMessage()->body)->toBe('Edited');
});

test('a post read that fails for any other reason is tried again with backoff, then dropped and reported', function (): void {
    Exceptions::fake();
    Http::fake(["{$this->ig}/18000000000000001*" => fn () => throw new RuntimeException('Read failed.')]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(ImportInboxPost::BACKOFF[0]);
    expect(InboxPendingMessage::query()->count())->toBe(1);

    $last = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $last->job->attempts = ImportInboxPost::MAX_ATTEMPTS;
    $last->handle();

    $last->assertNotReleased();
    expect(InboxPendingMessage::query()->count())->toBe(0);
    Exceptions::assertReported(fn (InboxPostUnavailableException $exception): bool => str_contains($exception->getMessage(), 'Dropped 1 inbox comments'));
});

test('a post the workspace removed from TryPost is not imported again and its comments stop waiting at once', function (): void {
    Exceptions::fake();
    Http::preventStrayRequests();
    AnalyticsPublication::factory()->create([
        'workspace_id' => $this->account->workspace_id,
        'social_account_id' => $this->account->id,
        'social_account_key' => app(ResolveAnalyticsAccountKey::class)->for($this->account),
        'remote_id' => '18000000000000001',
        'post_dismissed_at' => now(),
    ]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();
    expect(InboxPendingMessage::query()->count())->toBe(0)
        ->and(Post::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
});

test('importing the same post twice, or after the analytics sync imported it, keeps one post', function (): void {
    $publication = new DiscoveredPublication('18000000000000001', inboxTime('10:00', -2), PublicationContentType::Image, excerpt: 'Launch day');
    $subject = IncomingSubject::channelPublication($publication);

    $first = ImportInboxConversationPost::execute($this->account, $subject);
    $second = ImportInboxConversationPost::execute($this->account, $subject);

    expect($second)->toBe($first)
        ->and(Post::query()->count())->toBe(1)
        ->and(AnalyticsPublication::query()->count())->toBe(1);
});

test('a comment on a post TryPost published is linked to it, never imported as a second post', function (): void {
    $published = Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '18000000000000001']);
    Http::preventStrayRequests();

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1')]);

    expect(Post::query()->count())->toBe(1)
        ->and(InboxMessage::query()->sole()->conversation->post_id)->toBe($published->id);
});

test('a webhook and then a poll of the same comment keep one message, and the reverse too', function (bool $webhookFirst): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '18000000000000001']);
    $webhook = incomingCommentOnPost('c1', observedAt: inboxTime('10:00:05', -1));
    $poll = incomingCommentOnPost('c1');

    UpsertInboxMessages::execute($this->account, [$webhookFirst ? $webhook : $poll]);
    UpsertInboxMessages::execute($this->account, [$webhookFirst ? $poll : $webhook]);

    expect(InboxMessage::query()->count())->toBe(1)
        ->and(InboxConversation::query()->count())->toBe(1);
})->with(['webhook first' => [true], 'poll first' => [false]]);

test('a delivery Meta retries keeps one message, also while it waits for its post', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);
    fakeInstagramMediaRead($this->ig);

    HandleMetaWebhook::dispatchSync(instagramCommentWebhook());
    HandleMetaWebhook::dispatchSync(instagramCommentWebhook());

    expect(InboxPendingMessage::query()->count())->toBe(1);

    (new ImportInboxPost($this->account->id, '18000000000000001'))->handle();
    HandleMetaWebhook::dispatchSync(instagramCommentWebhook());

    expect(InboxMessage::query()->count())->toBe(1)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
});

test('an older delivery arriving after a newer one never overwrites it', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '18000000000000001']);

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', observedAt: inboxTime('12:00', -1), body: 'Edited twice')]);
    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', observedAt: inboxTime('11:00', -1), body: 'Edited once')]);

    expect(InboxMessage::query()->sole()->body)->toBe('Edited twice');

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', observedAt: inboxTime('13:00', -1), body: 'Edited three times')]);

    expect(InboxMessage::query()->sole()->body)->toBe('Edited three times');
});

test('a removal that arrives before its comment leaves the comment removed when it lands', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '18000000000000001']);

    RemoveInboxMessages::execute($this->account, ['c1']);
    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1')]);

    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull()
        ->and(InboxConversation::query()->sole()->open_count)->toBe(0);
});

test('a removal of a comment still waiting for its post drops it', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1')]);
    RemoveInboxMessages::execute($this->account, ['c1']);

    expect(InboxPendingMessage::query()->count())->toBe(0);
});

test('waiting comments are stored in time order once their post lands', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);
    $publication = new DiscoveredPublication('18000000000000001', inboxTime('10:00', -2), PublicationContentType::Image, excerpt: 'Launch day');
    $reply = new IncomingMessage(...[...get_object_vars(incomingCommentOnPost('c2', publication: $publication)), 'platformParentId' => 'c1', 'platformCreatedAt' => inboxTime('11:00', -1)]);

    UpsertInboxMessages::execute($this->account, [$reply, incomingCommentOnPost('c1', publication: $publication)]);
    (new ImportInboxPost($this->account->id, '18000000000000001'))->handle();

    $root = InboxMessage::query()->where('platform_message_id', 'c1')->sole();

    expect(InboxMessage::query()->where('platform_message_id', 'c2')->sole()->parent_id)->toBe($root->id)
        ->and(InboxConversation::query()->sole()->post_id)->toBe(Post::query()->sole()->id);
});

test('a mention only a webhook delivers is stored at once, with no post', function (): void {
    Http::preventStrayRequests();
    Http::fake(["{$this->ig}/18000000000000001*" => Http::response(['id' => '18000000000000001', 'owner' => ['id' => '17899999999999999']])]);

    HandleMetaWebhook::dispatchSync(instagramCommentWebhook(['text' => '@brand look']));

    $message = InboxMessage::query()->sole();

    expect($message->conversation->kind)->toBe(ConversationKind::Mention)
        ->and($message->conversation->post_id)->toBeNull()
        ->and(Post::query()->count())->toBe(0)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
});

test('the dispatcher queues the import again for comments still waiting', function (): void {
    Queue::fake([ImportInboxPost::class, SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    InboxPendingMessage::factory()->count(2)->create(['social_account_id' => $this->account->id, 'platform_post_id' => 'p1', 'platform_post_hash' => PlatformIdHash::hash('p1')]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => 'old', 'platform_post_hash' => PlatformIdHash::hash('old'), 'created_at' => now()->subDays(InboxPendingMessage::KEEP_DAYS + 1)]);

    $this->artisan('inbox:dispatch-sync')->assertSuccessful();

    Queue::assertPushed(ImportInboxPost::class, 1);
    Queue::assertPushed(ImportInboxPost::class, fn (ImportInboxPost $job): bool => $job->platformPostId === 'p1');
});

test('pruning drops comments that waited too long for their post', function (): void {
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'created_at' => now()->subDays(InboxPendingMessage::KEEP_DAYS + 1)]);
    $fresh = InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id]);

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxPendingMessage::query()->pluck('id')->all())->toBe([$fresh->id]);
});

test('a comment on a network without a single post read imports the post from what the comment told about it', function (array $media, string $thumbnail): void {
    Http::preventStrayRequests();
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->account->workspace_id]);
    $publishedAt = inboxTime('10:00', -2);
    $subject = IncomingSubject::channelPost('at://did:plc:brand/app.bsky.feed.post/3kpost', 'Launch day', IncomingMedia::listFromArray($media), 'https://bsky.app/profile/brand/post/3kpost', $publishedAt, '3kpost');

    $postId = ImportInboxConversationPost::execute($bluesky, $subject);

    $publication = AnalyticsPublication::query()->sole();

    expect(Post::query()->sole()->id)->toBe($postId)
        ->and($publication->remote_id)->toBe('3kpost')
        ->and($publication->post_id)->toBe($postId)
        ->and($publication->permalink)->toBe('https://bsky.app/profile/brand/post/3kpost')
        ->and($publication->excerpt)->toBe('Launch day')
        ->and($publication->content_type)->toBe(PublicationContentType::Unknown)
        ->and(data_get($publication->preview_metadata, 'thumbnail_url'))->toBe($thumbnail)
        ->and($publication->provider_published_at->equalTo($publishedAt))->toBeTrue();
})->with([
    'the media thumbnail' => [[['type' => 'video', 'url' => 'https://cdn.example/v.mp4', 'thumbnail_url' => 'https://cdn.example/v.jpg']], 'https://cdn.example/v.jpg'],
    'the media itself' => [[['type' => 'image', 'url' => 'https://cdn.example/1.jpg']], 'https://cdn.example/1.jpg'],
]);

test('a comment on a network without a single post read and with no publish time cannot import its post', function (): void {
    Http::preventStrayRequests();
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->account->workspace_id]);
    $subject = IncomingSubject::channelPost('at://did:plc:brand/app.bsky.feed.post/3kpost', 'Launch day', [], null, null, '3kpost');

    expect(fn () => ImportInboxConversationPost::execute($bluesky, $subject))
        ->toThrow(InboxPostUnavailableException::class, 'The network did not return the post 3kpost.');

    expect(AnalyticsPublication::query()->count())->toBe(0)
        ->and(Post::query()->count())->toBe(0);
});

test('a publication already linked to a post returns that post instead of importing another', function (): void {
    Http::preventStrayRequests();
    $post = Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'container-1']);
    AnalyticsPublication::factory()->create([
        'workspace_id' => $this->account->workspace_id,
        'social_account_id' => $this->account->id,
        'social_account_key' => app(ResolveAnalyticsAccountKey::class)->for($this->account),
        'remote_id' => '18000000000000001',
        'post_id' => $post->id,
    ]);
    $subject = IncomingSubject::channelPostId('18000000000000001');

    expect(ImportInboxConversationPost::execute($this->account, $subject))->toBe($post->id)
        ->and(Post::query()->count())->toBe(1);
    Queue::assertNotPushed(ImportExternalPostMedia::class);
});

test('a waiting comment lands under the TryPost post a disconnect of the same identity left on an unlinked publication', function (): void {
    Http::preventStrayRequests();
    $post = Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'container-1']);
    analyticsPublicationFor($this->account, ['social_account_id' => null, 'social_account_key' => fake()->uuid(), 'remote_id' => '18000000000000001', 'post_id' => $post->id]);
    createPendingComment($this->account, '18000000000000001', 'c1');

    (new ImportInboxPost($this->account->id, '18000000000000001'))->handle();

    expect(AnalyticsPublication::query()->count())->toBe(1)
        ->and(InboxMessage::query()->sole()->conversation->post_id)->toBe($post->id)
        ->and(Post::query()->count())->toBe(1);
});

test('a listed publication for another post is ignored and the post is read from the network', function (): void {
    fakeInstagramMediaRead($this->ig);
    $other = new DiscoveredPublication('18000000000000999', inboxTime('10:00', -2), PublicationContentType::Image, excerpt: 'Another post');
    $subject = IncomingSubject::fromArray([...IncomingSubject::channelPostId('18000000000000001')->toArray(), 'publication' => $other->toArray()]);

    ImportInboxConversationPost::execute($this->account, $subject);

    expect(AnalyticsPublication::query()->sole()->remote_id)->toBe('18000000000000001')
        ->and(Post::query()->sole()->content)->toBe('Launch day');
});

test('a publication that cannot become a post yet keeps its comments waiting', function (): void {
    Http::preventStrayRequests();
    AnalyticsPublication::factory()->create([
        'workspace_id' => $this->account->workspace_id,
        'social_account_id' => $this->account->id,
        'social_account_key' => app(ResolveAnalyticsAccountKey::class)->for($this->account),
        'remote_id' => '18000000000000001',
        'availability' => PublicationAvailability::Unavailable,
    ]);
    $subject = IncomingSubject::channelPostId('18000000000000001');

    expect(fn () => ImportInboxConversationPost::execute($this->account, $subject))
        ->toThrow(InboxPostUnavailableException::class, 'The post 18000000000000001 could not be imported yet.');

    expect(Post::query()->count())->toBe(0);
});

test('deleting a channel inbox drops the comments still waiting for their post, and only that channel', function (): void {
    $other = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->account->workspace_id]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id]);
    $kept = InboxPendingMessage::factory()->create(['social_account_id' => $other->id]);

    DeleteChannelInbox::forAccount($this->account);

    expect(InboxPendingMessage::query()->pluck('id')->all())->toBe([$kept->id]);
});

test('an older delivery of a waiting comment never overwrites the newer one, and the newer text is stored once the post lands', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);
    $publication = new DiscoveredPublication('18000000000000001', inboxTime('10:00', -2), PublicationContentType::Image, excerpt: 'Launch day');

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', publication: $publication, observedAt: inboxTime('12:00', -1), body: 'Edited twice')]);
    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1', publication: $publication, observedAt: inboxTime('11:00', -1), body: 'Edited once')]);

    expect(InboxPendingMessage::query()->sole()->incomingMessage()->body)->toBe('Edited twice');

    (new ImportInboxPost($this->account->id, '18000000000000001'))->handle();

    expect(InboxMessage::query()->sole()->body)->toBe('Edited twice');
});

test('several comments waiting on one post queue a single import of it', function (): void {
    Queue::fake([ImportInboxPost::class, ImportExternalPostMedia::class]);

    UpsertInboxMessages::execute($this->account, [incomingCommentOnPost('c1'), incomingCommentOnPost('c2'), incomingCommentOnPost('c3', postId: '18000000000000002')]);

    expect(InboxPendingMessage::query()->count())->toBe(3);
    Queue::assertPushed(ImportInboxPost::class, 2);
    Queue::assertPushed(ImportInboxPost::class, fn (ImportInboxPost $job): bool => $job->platformPostId === '18000000000000001');
    Queue::assertPushed(ImportInboxPost::class, fn (ImportInboxPost $job): bool => $job->platformPostId === '18000000000000002');
});
test('a comment that starts waiting while its post is imported is stored in the same run', function (): void {
    $pending = fn (string $id): InboxPendingMessage => InboxPendingMessage::factory()->create([
        'social_account_id' => $this->account->id,
        'platform_post_id' => '18000000000000001',
        'platform_post_hash' => PlatformIdHash::hash('18000000000000001'),
        'platform_message_hash' => PlatformIdHash::hash($id),
        'incoming_message' => incomingCommentOnPost($id)->toArray(),
    ]);
    $pending('c1');
    Http::fake(["{$this->ig}/18000000000000001*" => function () use ($pending) {
        $pending('c2');

        return Http::response([
            'id' => '18000000000000001',
            'owner' => ['id' => '17841400000000001'],
            'media_type' => 'IMAGE',
            'media_product_type' => 'FEED',
            'permalink' => 'https://www.instagram.com/p/abc/',
            'timestamp' => inboxTime('10:00', -2)->format('Y-m-d\TH:i:sO'),
        ]);
    }]);

    (new ImportInboxPost($this->account->id, '18000000000000001'))->handle();

    expect(InboxMessage::query()->pluck('platform_message_id')->sort()->values()->all())->toBe(['c1', 'c2'])
        ->and(InboxPendingMessage::query()->count())->toBe(0);
});

test('each later attempt waits longer before the post is read again', function (int $attempts, int $delay): void {
    Http::fake(["{$this->ig}/18000000000000001*" => Http::response(['error' => ['code' => 10, 'message' => 'no permission']], 403)]);
    InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->job->attempts = $attempts;
    $job->handle();

    $job->assertReleased($delay);
})->with([[1, 60], [2, 300], [3, 1800], [4, 7200]]);

test('an import for a channel that is gone or with nothing waiting reads nothing', function (bool $channelGone): void {
    Http::preventStrayRequests();

    if ($channelGone) {
        InboxPendingMessage::factory()->create(['social_account_id' => $this->account->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);
        $this->account->delete();
    }

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();
    expect(Post::query()->count())->toBe(0);
})->with(['channel gone' => [true], 'nothing waiting' => [false]]);

function createPendingComment(SocialAccount $account, string $postId, string $commentId): void
{
    InboxPendingMessage::factory()->create([
        'social_account_id' => $account->id,
        'platform_post_id' => $postId,
        'platform_post_hash' => PlatformIdHash::hash($postId),
        'platform_message_hash' => PlatformIdHash::hash($commentId),
        'incoming_message' => incomingCommentOnPost($commentId, $postId)->toArray(),
    ]);
}

test('a comment on a Facebook video TryPost lacks reads that post by id and imports it with the video preview', function (): void {
    $graph = config('trypost.platforms.facebook.graph_api');
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    createPendingComment($page, 'page-1_post-9', 'fc1');
    Http::fake([
        "{$graph}/page-1_post-9*" => Http::response([
            'id' => 'page-1_post-9',
            'message' => 'Our launch video',
            'created_time' => inboxTime('10:00', -2)->format('Y-m-d\TH:i:sO'),
            'permalink_url' => 'https://www.facebook.com/page-1/posts/9',
            'from' => ['id' => 'page-1'],
            'attachments' => ['data' => [['media_type' => 'video', 'type' => 'video_inline', 'target' => ['id' => 'video-9'], 'media' => ['image' => ['src' => 'https://cdn.example/small.jpg']]]]],
        ]),
        "{$graph}/video-9*" => Http::response(['picture' => 'https://cdn.example/video-9.jpg']),
    ]);

    (new ImportInboxPost($page->id, 'page-1_post-9'))->handle();

    $publication = AnalyticsPublication::query()->sole();

    expect(Post::query()->sole()->content)->toBe('Our launch video')
        ->and($publication->permalink)->toBe('https://www.facebook.com/page-1/posts/9')
        ->and(data_get($publication->preview_metadata, 'thumbnail_url'))->toBe('https://cdn.example/video-9.jpg')
        ->and(InboxMessage::query()->sole()->conversation->post_id)->toBe(Post::query()->sole()->id);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$graph}/page-1_post-9?") && str_contains(urldecode($request->url()), 'from{id}'));
});

test('a comment on a Threads post TryPost lacks reads that post by id and imports it', function (): void {
    $graph = config('trypost.platforms.threads.graph_api');
    $threads = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'token_expires_at' => now()->addDays(30)]);
    createPendingComment($threads, 'thread-9', 'tc1');
    Http::fake(["{$graph}/thread-9*" => Http::response([
        'id' => 'thread-9',
        'media_product_type' => 'THREADS',
        'media_type' => 'TEXT_POST',
        'permalink' => 'https://www.threads.net/@brand/post/abc',
        'text' => 'Our thread',
        'timestamp' => inboxTime('10:00', -2)->format('Y-m-d\TH:i:sO'),
    ])]);

    (new ImportInboxPost($threads->id, 'thread-9'))->handle();

    expect(Post::query()->sole()->content)->toBe('Our thread')
        ->and(AnalyticsPublication::query()->sole()->permalink)->toBe('https://www.threads.net/@brand/post/abc')
        ->and(InboxMessage::query()->sole()->conversation->post_id)->toBe(Post::query()->sole()->id);
});

test('a post the network answers without its id or time, or that another account wrote, is not imported and its comments stop waiting', function (string $platform, array $row): void {
    $account = match ($platform) {
        'facebook' => SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]),
        'threads' => SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'token_expires_at' => now()->addDays(30)]),
    };
    createPendingComment($account, 'post-9', 'c9');
    $publishedAt = inboxTime('10:00', -2)->format('Y-m-d\TH:i:sO');
    Http::fake([config("trypost.platforms.{$platform}.graph_api").'/post-9*' => Http::response(array_map(fn (mixed $value): mixed => $value === 'published' ? $publishedAt : $value, $row))]);
    Exceptions::fake();

    $job = (new ImportInboxPost($account->id, 'post-9'))->withFakeQueueInteractions();
    $job->handle();

    expect(Post::query()->count())->toBe(0)
        ->and(AnalyticsPublication::query()->count())->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
})->with([
    'facebook, empty' => ['facebook', []],
    'facebook, no time' => ['facebook', ['id' => 'post-9', 'from' => ['id' => 'page-1']]],
    'facebook, another author' => ['facebook', ['id' => 'post-9', 'created_time' => 'published', 'from' => ['id' => 'visitor-1']]],
    'threads, empty' => ['threads', []],
    'threads, no id' => ['threads', ['timestamp' => 'published']],
]);

test('a comment on a Facebook video TryPost published under its video id lands under that post', function (bool $waiting): void {
    Http::preventStrayRequests();
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $post = Post::factory()->forAccount($page)->published()->create(['platform_post_id' => 'video-9']);
    AnalyticsPublication::factory()->create([
        'workspace_id' => $page->workspace_id,
        'social_account_id' => $page->id,
        'social_account_key' => app(ResolveAnalyticsAccountKey::class)->for($page),
        'remote_id' => 'page-1_post-9',
        'post_id' => $post->id,
    ]);

    if ($waiting) {
        createPendingComment($page, 'page-1_post-9', 'fc1');
        (new ImportInboxPost($page->id, 'page-1_post-9'))->handle();
    } else {
        UpsertInboxMessages::execute($page, [incomingCommentOnPost('fc1', 'page-1_post-9')]);
    }

    expect(InboxMessage::query()->sole()->conversation->post_id)->toBe($post->id)
        ->and(InboxPendingMessage::query()->count())->toBe(0)
        ->and(Post::query()->count())->toBe(1);
    Queue::assertNotPushed(ImportInboxPost::class);
})->with(['waiting for its post' => [true], 'delivered' => [false]]);

test('a comment on a Facebook video or photo TryPost published, before analytics listed its Page post, lands under that post without importing a copy', function (string $mediaId, array $attachment, ?string $statusType, bool $waiting): void {
    $graph = config('trypost.platforms.facebook.graph_api');
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $publishedAt = now()->subHours(2)->startOfSecond();
    $post = Post::factory()->forAccount($page)->published()->create(['platform_post_id' => $mediaId, 'published_at' => $publishedAt]);
    Http::fake([
        "{$graph}/page-1_post-9*" => Http::response([
            'id' => 'page-1_post-9',
            'message' => 'Our launch',
            'created_time' => $publishedAt->format('Y-m-d\TH:i:sO'),
            'status_type' => $statusType,
            'from' => ['id' => 'page-1'],
            'attachments' => ['data' => [$attachment]],
        ]),
        "{$graph}/{$mediaId}*" => Http::response(['picture' => "https://cdn.example/{$mediaId}.jpg"]),
    ]);

    if ($waiting) {
        createPendingComment($page, 'page-1_post-9', 'fc1');
        (new ImportInboxPost($page->id, 'page-1_post-9'))->handle();
    } else {
        $publication = new DiscoveredPublication(
            providerPostId: 'page-1_post-9',
            publishedAt: $publishedAt,
            contentType: PublicationContentType::Video,
            providerMetadata: [FacebookMediaKey::Video->value => $mediaId],
        );
        UpsertInboxMessages::execute($page, [incomingCommentOnPost('fc1', 'page-1_post-9', $publication)]);
    }

    expect(Post::query()->count())->toBe(1)
        ->and(AnalyticsPublication::query()->sole()->post_id)->toBe($post->id)
        ->and(InboxMessage::query()->sole()->conversation->post_id)->toBe($post->id)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
    Queue::assertNotPushed(ImportExternalPostMedia::class);
})->with([
    'a video waiting for its post' => ['video-9', ['media_type' => 'video', 'type' => 'video_inline', 'target' => ['id' => 'video-9']], null, true],
    'a photo waiting for its post' => ['photo-9', ['media_type' => 'photo', 'type' => 'photo', 'target' => ['id' => 'photo-9']], 'added_photos', true],
    'a video delivered with the publication the poll listed' => ['video-9', ['media_type' => 'video', 'type' => 'video_inline', 'target' => ['id' => 'video-9']], null, false],
]);

test('a waiting comment the import could not store under its post keeps waiting instead of being dropped', function (): void {
    Http::preventStrayRequests();
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $otherPage = SocialAccount::factory()->facebook()->create(['workspace_id' => $page->workspace_id]);
    AnalyticsPublication::factory()->create([
        'workspace_id' => $page->workspace_id,
        'social_account_id' => $page->id,
        'social_account_key' => app(ResolveAnalyticsAccountKey::class)->for($page),
        'remote_id' => 'page-1_post-9',
        'post_id' => Post::factory()->forAccount($otherPage)->published()->create()->id,
    ]);
    createPendingComment($page, 'page-1_post-9', 'fc1');

    (new ImportInboxPost($page->id, 'page-1_post-9'))->handle();

    expect(InboxMessage::query()->count())->toBe(0)
        ->and(InboxPendingMessage::query()->sole()->platform_message_hash)->toBe(PlatformIdHash::hash('fc1'));
});

test('an import for an account without the inbox reads nothing and leaves its comments to the prune', function (Closure $withoutInbox): void {
    Http::preventStrayRequests();
    createPendingComment($this->account, '18000000000000001', 'c1');
    $withoutInbox($this->account);

    $job = (new ImportInboxPost($this->account->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();
    expect(Post::query()->count())->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0)
        ->and(InboxPendingMessage::query()->sole()->platform_message_hash)->toBe(PlatformIdHash::hash('c1'));
})->with([
    'the inbox flag off' => [fn () => defineInboxFlag(false)],
    'no app access' => [fn (SocialAccount $account) => removeAppAccess($account->workspace->account)],
]);
