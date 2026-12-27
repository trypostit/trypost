<?php

declare(strict_types=1);

use App\Actions\Inbox\DeleteChannelInbox;
use App\Actions\Inbox\StoreInboxMedia;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Actions\Workspace\PurgeWorkspace;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Events\InboxUpdated;
use App\Jobs\Inbox\StoreInboxMediaJob;
use App\Jobs\Media\DeleteMediaFiles;
use App\Jobs\Media\ImportRemoteMedia;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Queue\SyncQueue;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    fakePublicDns();
    Event::fake([InboxUpdated::class]);
    $this->png = file_get_contents(base_path('tests/fixtures/1x1.png'));
    $this->account = SocialAccount::factory()->instagram()->create();
    $this->photo = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=111&signature=first';
    $this->avatar = 'https://scontent-gru1-1.cdninstagram.com/v/t51/ana_n.jpg?oh=first';
});

/**
 * @param  list<array<string, string>>  $media
 * @param  array<string, mixed>  $meta
 */
function incomingDirectMessageWithMedia(string $id, array $media, ?string $avatar, array $meta = [], ?string $participantAvatar = null): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::DirectMessage,
        subject: IncomingSubject::directConversation('igsid-1', new IncomingParticipant('Ana Fan', 'ana.fan', $participantAvatar), null),
        platformMessageId: $id,
        platformParentId: null,
        direction: MessageDirection::Inbound,
        authorPlatformId: 'igsid-1',
        authorName: 'Ana Fan',
        authorUsername: 'ana.fan',
        authorAvatarUrl: $avatar,
        body: 'Look',
        media: IncomingMedia::listFromArray($media),
        platformUrl: null,
        platformCreatedAt: inboxTime('10:00'),
        meta: $meta,
    );
}

function storeInboxMediaNow(HoldsInboxMedia $target, bool $lastAttempt = true): bool
{
    return StoreInboxMedia::execute($target->fresh(), $lastAttempt, ImportRemoteMedia::timeoutSeconds());
}

test('an upsert linking a network file queues its copy on the media imports queue', function () {
    Queue::fake([StoreInboxMediaJob::class]);

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], $this->avatar, participantAvatar: $this->avatar));

    Queue::assertPushedOn(ImportRemoteMedia::QUEUE, StoreInboxMediaJob::class, fn (StoreInboxMediaJob $job): bool => $job->target instanceof InboxMessage);
    Queue::assertPushed(StoreInboxMediaJob::class, fn (StoreInboxMediaJob $job): bool => $job->target instanceof InboxConversation);
});

test('files already in our storage keep their path, inline data is dropped and nothing is queued', function () {
    Storage::fake(config('filesystems.default'), ['url' => 'https://cdn.trypost.test']);
    Queue::fake([StoreInboxMediaJob::class]);
    $ours = Storage::url('medias/photo.jpg');

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $ours], ['type' => 'image', 'url' => 'data:image/png;base64,iVBORw0KGgo=']], Storage::url('avatars/me.jpg'), participantAvatar: Storage::url('avatars/ana.jpg')));

    $message = InboxMessage::query()->sole();
    Queue::assertNotPushed(StoreInboxMediaJob::class);
    expect($message->media)->toEqual([['type' => 'image', 'path' => 'medias/photo.jpg'], ['type' => 'image']])
        ->and($message->author_avatar_path)->toBeNull()
        ->and($message->conversation->participant_avatar_path)->toBe('avatars/ana.jpg')
        ->and(data_get($message->media_storage, InboxMediaSlots::PENDING_KEY))->toBeNull();
});

test('the job copies the media and the shared content of a direct message and stores their paths', function () {
    $thumbnail = 'https://scontent.xx.fbcdn.net/v/t39/post.jpg?oh=first';
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png), 'https://scontent-gru1-1.cdninstagram.com/*' => Http::response($this->png), 'https://scontent.xx.fbcdn.net/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], $this->avatar, ['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc', 'thumbnail_url' => $thumbnail]]));
    Event::fake([InboxUpdated::class]);

    (new StoreInboxMediaJob($message->fresh()))->handle();

    $message->refresh();
    $rows = $message->media()->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->every(fn (Media $media): bool => $media->collection === Media::COLLECTION_MEDIA && $media->mediable_type === $message->getMorphClass() && $media->upload_token === null && $media->workspace_id === $this->account->workspace_id))->toBeTrue()
        ->and($rows->pluck('path')->all())->toEqualCanonicalizing([data_get($message->media, '0.path'), data_get($message->content, 'thumbnail_path')])
        ->and($message->author_avatar_path)->toBeNull()
        ->and(data_get($message->media_storage, InboxMediaSlots::PENDING_KEY))->toBeNull()
        ->and(data_get($message->content, 'url'))->toBe('https://www.instagram.com/p/abc')
        ->and($message->body)->toBe('Look')
        ->and(InboxMediaSlots::pendingLinks($message))->toBe([]);
    $rows->each(fn (Media $media) => Storage::assertExists($media->path));
    Event::assertDispatchedTimes(InboxUpdated::class, 1);
});

test('a later read with freshly signed links keeps the copies and queues nothing', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png), 'https://scontent-gru1-1.cdninstagram.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], $this->avatar));
    storeInboxMediaNow($message);
    $stored = $message->fresh();
    Queue::fake([StoreInboxMediaJob::class]);

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => str_replace('first', 'second', $this->photo)]], str_replace('first', 'second', $this->avatar)));
    storeInboxMediaNow($message);

    expect($message->fresh()->media)->toEqual($stored->media)
        ->and(data_get($stored->media, '0.path'))->not->toBeNull()
        ->and($message->media()->count())->toBe(1);
    Queue::assertNotPushed(StoreInboxMediaJob::class);
});

test('a read that changes the item empties the slot until the new file is copied and queues it', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    storeInboxMediaNow($message);
    Queue::fake([StoreInboxMediaJob::class]);

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'video', 'url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222']], null));

    expect($message->fresh()->media)->toEqual([['type' => 'video']])
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe(['media.0.path' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222']);
    Queue::assertPushed(StoreInboxMediaJob::class);
});

test('an expired link is retried, then left empty and never queued again', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response('', 403)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));

    expect(storeInboxMediaNow($message, lastAttempt: false))->toBeTrue()
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->not->toBe([]);

    expect(storeInboxMediaNow($message))->toBeFalse()
        ->and($message->fresh()->media)->toEqual([['type' => 'image']])
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([])
        ->and(Media::query()->count())->toBe(0);

    Queue::fake([StoreInboxMediaJob::class]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => str_replace('first', 'second', $this->photo)]], null));
    Queue::assertNotPushed(StoreInboxMediaJob::class);
});

test('a missing file is given up on its last attempt', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response('', 404)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));

    storeInboxMediaNow($message);

    expect(InboxMediaSlots::markerOf(InboxMediaSlots::source($message->fresh()), 'media.0.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED);
});

test('a file over the size limit is given up at once', function () {
    config()->set('trypost.media.max_size_mb.image', 1);
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png.str_repeat("\0", 2 * 1024 * 1024))]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));

    expect(storeInboxMediaNow($message, lastAttempt: false))->toBeFalse()
        ->and($message->fresh()->media)->toEqual([['type' => 'image']])
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([])
        ->and(Media::query()->count())->toBe(0);
});

test('running the job again stores nothing twice', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));

    storeInboxMediaNow($message);
    storeInboxMediaNow($message);

    expect(Media::query()->count())->toBe(1);
    Http::assertSentCount(1);
});

test('a copy made while a newer read changed the link is discarded and the slot waits for the new link', function () {
    Queue::fake([StoreInboxMediaJob::class]);
    $newer = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222';
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    Http::fake(['https://lookaside.fbsbx.com/*' => function () use ($newer) {
        UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $newer]], null));

        return Http::response($this->png);
    }]);

    storeInboxMediaNow($message);

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::allFiles())->toBe([])
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe(['media.0.path' => $newer]);
});

test('a copy made for a message deleted during the download is deleted', function () {
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    $target = $message->fresh();
    Http::fake(['https://lookaside.fbsbx.com/*' => function () use ($message) {
        InboxMessage::query()->whereKey($message->id)->delete();

        return Http::response($this->png);
    }]);

    expect(StoreInboxMedia::execute($target, true, ImportRemoteMedia::timeoutSeconds()))->toBeFalse();

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::allFiles())->toBe([]);
});

test('a copy whose row fails to save is deleted and the failure is rethrown', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    InboxMessage::saving(fn (): never => throw new RuntimeException('Saving failed.'));

    expect(fn () => storeInboxMediaNow($message))->toThrow(RuntimeException::class, 'Saving failed.');

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::allFiles())->toBe([]);
});

test('a media job that dies marks every pending file unstored and they are never queued again', function () {
    Queue::fake([StoreInboxMediaJob::class]);
    $second = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222';
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo], ['type' => 'image', 'url' => $second]], null));

    (new StoreInboxMediaJob($message->fresh()))->failed(new RuntimeException('Timed out.'));

    $source = InboxMediaSlots::source($message->fresh());
    expect(InboxMediaSlots::markerOf($source, 'media.0.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED)
        ->and(InboxMediaSlots::markerOf($source, 'media.1.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED)
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([]);

    Queue::fake([StoreInboxMediaJob::class]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => str_replace('first', 'second', $this->photo)], ['type' => 'image', 'url' => $second]], null));
    Queue::assertNotPushed(StoreInboxMediaJob::class);
});

test('a link to a private address is never fetched and ends unstored', function () {
    Http::preventStrayRequests();
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => 'http://169.254.169.254/latest/meta-data.png']], null));

    storeInboxMediaNow($message);

    expect(InboxMediaSlots::markerOf(InboxMediaSlots::source($message->fresh()), 'media.0.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED)
        ->and(Media::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('the conversation owns its participant avatar and skips subject media shown by its post', function () {
    Http::fake(['https://scontent-gru1-1.cdninstagram.com/*' => Http::response($this->png)]);
    $post = Post::factory()->forAccount($this->account)->create();
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'post_id' => $post->id,
        ...InboxMediaSlots::fromNetwork([
            'participant_avatar_url' => $this->avatar,
            'subject_media' => [['type' => 'image', 'url' => 'https://scontent.xx.fbcdn.net/v/post.jpg']],
        ]),
    ]);

    storeInboxMediaNow($conversation);

    $conversation->refresh();
    expect($conversation->media()->sole()->path)->toBe($conversation->participant_avatar_path)
        ->and($conversation->subject_media)->toEqual([['type' => 'image']]);
});

test('disconnecting a channel deletes its inbox copies and their files', function () {
    Bus::fake();
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    $message = InboxMessage::factory()->for($conversation, 'conversation')->create();
    Media::factory()->ownedByInboxMessage($message)->create(['path' => 'medias/message.jpg']);
    Media::factory()->ownedByInboxConversation($conversation)->create(['path' => 'medias/avatar.jpg']);

    DeleteChannelInbox::forAccount($this->account);
    $this->account->delete();

    expect(Media::query()->count())->toBe(0)
        ->and(InboxConversation::query()->count())->toBe(0);
    Bus::assertDispatched(fn (DeleteMediaFiles $job): bool => in_array('medias/message.jpg', $job->paths, true));
});

test('deleting a channel inbox leaves the copies of another channel alone', function () {
    Bus::fake();
    $message = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $this->account->id]), 'conversation')->create();
    Media::factory()->ownedByInboxMessage($message)->create(['path' => 'medias/mine.jpg']);
    $other = InboxMessage::factory()->create();
    $kept = Media::factory()->ownedByInboxMessage($other)->create(['path' => 'medias/theirs.jpg']);

    DeleteChannelInbox::forAccount($this->account);

    expect(Media::query()->pluck('id')->all())->toBe([$kept->id]);
    Bus::assertNotDispatched(DeleteMediaFiles::class, fn (DeleteMediaFiles $job): bool => in_array('medias/theirs.jpg', $job->paths, true));
});

test('pruning old threads deletes their copies', function () {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    $message = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_created_at' => now()->subYears(2)]);
    Media::factory()->ownedByInboxMessage($message)->create();
    Media::factory()->ownedByInboxConversation($conversation)->create();

    $this->artisan('inbox:prune')->assertSuccessful();

    expect(InboxMessage::query()->count())->toBe(0)
        ->and(InboxConversation::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0);
});

test('purging the workspace deletes its inbox copies', function () {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    $message = InboxMessage::factory()->for($conversation, 'conversation')->create();
    Media::factory()->ownedByInboxMessage($message)->create();

    PurgeWorkspace::execute($this->account->workspace);

    expect(Media::query()->count())->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0);
});

test('deleting a conversation deletes its own copies and its messages\' copies', function () {
    Bus::fake();
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    $message = InboxMessage::factory()->for($conversation, 'conversation')->create();
    $kept = Media::factory()->ownedByInboxMessage(InboxMessage::factory()->create())->create();
    Media::factory()->ownedByInboxMessage($message)->create(['path' => 'medias/message.jpg']);
    Media::factory()->ownedByInboxConversation($conversation)->create(['path' => 'medias/avatar.jpg']);

    $conversation->delete();

    expect(Media::query()->pluck('id')->all())->toBe([$kept->id]);
    Bus::assertDispatched(fn (DeleteMediaFiles $job): bool => in_array('medias/message.jpg', $job->paths, true));
    Bus::assertDispatched(fn (DeleteMediaFiles $job): bool => in_array('medias/avatar.jpg', $job->paths, true));
});

test('deleting a message deletes its copies', function () {
    $message = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $this->account->id]), 'conversation')->create();
    Media::factory()->ownedByInboxMessage($message)->create();

    $message->delete();

    expect(Media::query()->count())->toBe(0);
});

test('the backfill queues every row still linking a network file', function () {
    Storage::fake(config('filesystems.default'), ['url' => 'https://cdn.trypost.test']);
    Queue::fake([StoreInboxMediaJob::class]);
    $network = fn (string $url): array => InboxMediaSlots::fromNetwork(['media' => [['type' => 'image', 'url' => $url]]]);
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, ...InboxMediaSlots::fromNetwork(['participant_avatar_url' => $this->avatar])]);
    InboxMessage::factory()->for($conversation, 'conversation')->create($network($this->photo));
    InboxMessage::factory()->for($conversation, 'conversation')->create($network('https://cdn.bsky.app/img/feed_thumbnail/plain/did:plc:fan/bafy@jpeg'));
    InboxMessage::factory()->for($conversation, 'conversation')->create($network(Storage::url('medias/copy.jpg')));

    $this->artisan('inbox:store-media')->assertSuccessful();

    Queue::assertPushed(StoreInboxMediaJob::class, 3);
});

test('the job waits a minute, then five, then gives the file up on its last attempt', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response('', 403)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    $attempt = function (int $attempts) use ($message): StoreInboxMediaJob {
        $job = (new StoreInboxMediaJob($message->fresh()))->withFakeQueueInteractions();
        $job->job->attempts = $attempts;
        $job->handle();

        return $job;
    };

    $attempt(1)->assertReleased(delay: 60);
    $attempt(2)->assertReleased(delay: 300);

    expect(InboxMediaSlots::pendingLinks($message->fresh()))->not->toBe([]);

    $attempt(3)->assertNotReleased();

    expect(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([])
        ->and(InboxMediaSlots::markerOf(InboxMediaSlots::source($message->fresh()), 'media.0.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED);
});

test('a job that times out leaves its files unstored, and one whose row is gone does nothing', function () {
    Http::fake();
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));

    (new StoreInboxMediaJob($message->fresh()))->failed(new TimeoutExceededException);

    expect(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([])
        ->and(InboxMediaSlots::markerOf(InboxMediaSlots::source($message->fresh()), 'media.0.path'))->toBe(InboxMediaSlots::MARKER_UNSTORED);

    $gone = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m2', [['type' => 'image', 'url' => $this->photo]], null));
    $job = new StoreInboxMediaJob($gone);
    $gone->delete();
    $queue = new SyncQueue;
    $queue->setContainer(app());
    $queue->setConnectionName('sync');
    $queue->push($job);

    Http::assertNothingSent();
});

test('a read with fewer media keeps the copies of the items still there and drops the slot of the one gone', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => fn () => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $second = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222';
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo], ['type' => 'image', 'url' => $second]], null));
    storeInboxMediaNow($message);
    $stored = $message->fresh();
    Queue::fake([StoreInboxMediaJob::class]);

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => str_replace('first', 'second', $this->photo)]], null));

    $source = InboxMediaSlots::source($message->fresh());

    expect($message->fresh()->media)->toEqual([data_get($stored->media, '0')])
        ->and(InboxMediaSlots::markerOf($source, 'media.0.path'))->not->toBeNull()
        ->and(InboxMediaSlots::markerOf($source, 'media.1.path'))->toBeNull()
        ->and(InboxMediaSlots::pendingLinks($message->fresh()))->toBe([]);
    Queue::assertNotPushed(StoreInboxMediaJob::class);
});

test('a read with fewer media deletes the copy of the item gone and keeps the copy still shown', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => fn () => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $second = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222';
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo], ['type' => 'image', 'url' => $second]], null));
    storeInboxMediaNow($message);
    $kept = InboxMediaSlots::markerOf(InboxMediaSlots::source($message->fresh()), 'media.0.path');

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => str_replace('first', 'second', $this->photo)]], null));

    expect(Media::query()->pluck('id')->all())->toBe([$kept])
        ->and(Storage::allFiles())->toBe([data_get($message->fresh()->media, '0.path')]);
});

test('a read that changes an item deletes the copy it replaced', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    storeInboxMediaNow($message);

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'video', 'url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222']], null));

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::allFiles())->toBe([]);
});

test('an older delivery with fewer media deletes no copy', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => fn () => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $second = 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222';
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo], ['type' => 'image', 'url' => $second]], null)->withObservedAt(inboxTime('12:00')));
    storeInboxMediaNow($message);
    $stored = $message->fresh();

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'video', 'url' => $second]], null)->withObservedAt(inboxTime('11:00')));

    expect($message->fresh()->media)->toEqual($stored->media)
        ->and($message->media()->count())->toBe(2)
        ->and(Storage::allFiles())->toHaveCount(2);
});

test('a re-read never deletes a copy another row owns', function () {
    Http::fake(['https://lookaside.fbsbx.com/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'image', 'url' => $this->photo]], null));
    storeInboxMediaNow($message);
    $other = Media::factory()->ownedByInboxMessage(InboxMessage::factory()->create())->create();
    $message->refresh();
    $message->forceFill(['media_storage' => [...(array) $message->media_storage, InboxMediaSlots::MARKERS_KEY => ['media:0:path' => $other->id]]])->save();

    UpsertInboxMessage::execute($this->account, incomingDirectMessageWithMedia('m1', [['type' => 'video', 'url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=222']], null));

    expect(Media::query()->whereKey($other->id)->exists())->toBeTrue();
});

/** @param  list<array<string, string>>  $media */
function inboxMentionWithSubjectMedia(array $media): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Mention,
        subject: IncomingSubject::post('post-9', 'Look at this', IncomingMedia::listFromArray($media), null, null, new IncomingParticipant('Ana Fan', 'ana.fan', null)),
        platformMessageId: 'm1',
        platformParentId: null,
        direction: MessageDirection::Inbound,
        authorPlatformId: 'fan-1',
        authorName: 'Ana Fan',
        authorUsername: 'ana.fan',
        authorAvatarUrl: null,
        body: 'Look @brand',
        media: [],
        platformUrl: null,
        platformCreatedAt: inboxTime('10:00'),
    );
}

test('a re-read of a mention whose post shows fewer media deletes the copy of the item gone and keeps the one still shown', function () {
    Http::fake(['https://scontent.xx.fbcdn.net/*' => fn () => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $first = 'https://scontent.xx.fbcdn.net/v/first.jpg?oh=1';
    $message = UpsertInboxMessage::execute($this->account, inboxMentionWithSubjectMedia([['type' => 'image', 'url' => $first], ['type' => 'image', 'url' => 'https://scontent.xx.fbcdn.net/v/second.jpg']]));
    storeInboxMediaNow($message->conversation);
    $kept = InboxMediaSlots::markerOf(InboxMediaSlots::source($message->conversation->fresh()), 'subject_media.0.path');

    UpsertInboxMessage::execute($this->account, inboxMentionWithSubjectMedia([['type' => 'image', 'url' => str_replace('oh=1', 'oh=2', $first)]]));

    expect(Media::query()->pluck('id')->all())->toBe([$kept])
        ->and(Storage::allFiles())->toBe([data_get($message->conversation->fresh()->subject_media, '0.path')]);
});

test('a re-read of a mention whose post media changed deletes the copy it replaced', function () {
    Http::fake(['https://scontent.xx.fbcdn.net/*' => Http::response($this->png)]);
    Queue::fake([StoreInboxMediaJob::class]);
    $message = UpsertInboxMessage::execute($this->account, inboxMentionWithSubjectMedia([['type' => 'image', 'url' => 'https://scontent.xx.fbcdn.net/v/first.jpg']]));
    storeInboxMediaNow($message->conversation);

    UpsertInboxMessage::execute($this->account, inboxMentionWithSubjectMedia([['type' => 'video', 'url' => 'https://scontent.xx.fbcdn.net/v/clip.mp4']]));

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::allFiles())->toBe([]);
});
