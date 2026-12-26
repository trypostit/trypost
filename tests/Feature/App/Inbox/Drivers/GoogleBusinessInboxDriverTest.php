<?php

declare(strict_types=1);

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\IncomingMedia;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Inbox\ReviewReplyState;
use App\Enums\Media\Type as MediaType;
use App\Enums\SocialAccount\Status;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\GoogleBusinessPublishException;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\GoogleBusinessInboxDriver;
use App\Services\Social\ConnectionVerifier;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->googleBusiness()->create(['token_expires_at' => now()->addHour()]);
    $this->api = config('trypost.platforms.google_business.reviews_api');
    $this->location = 'accounts/123456789/locations/987654321';
    $this->since = inboxDay(-30);
});

function googleReview(string $id, string $updatedAt, ?array $reply = null, string $stars = 'FOUR'): array
{
    return array_filter([
        'name' => "accounts/123456789/locations/987654321/reviews/{$id}",
        'reviewId' => $id,
        'reviewer' => ['displayName' => 'Ana Souza', 'profilePhotoUrl' => 'https://lh3.googleusercontent.com/ana.jpg', 'isAnonymous' => false],
        'starRating' => $stars,
        'comment' => 'Great coffee',
        'createTime' => inboxTime('10:00', -1)->toIso8601ZuluString(),
        'updateTime' => $updatedAt,
        'reviewReply' => $reply,
        'reviewReplyUrl' => "https://business.google.com/reviews/reply/{$id}",
    ]);
}

test('poll maps a review and its reply and stops at the watermark', function (): void {
    Http::fake([
        "{$this->api}/{$this->location}/reviews*" => Http::response([
            'reviews' => [
                googleReview('r2', inboxTime('10:00')->toIso8601ZuluString(), ['comment' => 'Thank you!', 'updateTime' => inboxTime('11:00')->toIso8601ZuluString(), 'reviewReplyState' => 'APPROVED']),
                googleReview('r1', inboxTime('10:00', -6)->toIso8601ZuluString()),
            ],
            'nextPageToken' => 'next',
        ]),
    ]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect($result->messages)->toHaveCount(2)
        ->and($result->messages[0]->kind)->toBe(ConversationKind::Review)
        ->and($result->messages[0]->rating)->toBe(4)
        ->and($result->messages[0]->direction)->toBe(MessageDirection::Inbound)
        ->and($result->messages[0]->subject->participant?->name)->toBe('Ana Souza')
        ->and($result->messages[0]->subject->text)->toBe('Great coffee')
        ->and($result->messages[1]->platformMessageId)->toBe("{$this->location}/reviews/r2/reply")
        ->and($result->messages[1]->platformParentId)->toBe("{$this->location}/reviews/r2")
        ->and($result->messages[1]->direction)->toBe(MessageDirection::Outbound)
        ->and($result->messages[1]->reviewReplyState)->toBe(ReviewReplyState::Approved)
        ->and($result->cursor)->toBe(inboxTime('10:00')->toIso8601ZuluString());
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'orderBy=updateTime') && str_contains($request->url(), 'pageSize=50'));
});

test('a pending reply is rechecked until google decides', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Review]);
    InboxMessage::factory()->outbound()->for($conversation, 'conversation')->create([
        'platform_message_id' => "{$this->location}/reviews/r1/reply",
        'platform_message_hash' => PlatformIdHash::hash("{$this->location}/reviews/r1/reply"),
        'review_reply_state' => ReviewReplyState::Pending,
    ]);
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(googleReview('r1', inboxTime('10:00', -15)->toIso8601ZuluString(), [
            'comment' => 'Thanks', 'updateTime' => inboxTime('11:00', -15)->toIso8601ZuluString(), 'reviewReplyState' => 'REJECTED', 'policyViolation' => 'OBSCENITY_AND_PROFANITY',
        ])),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    $reply = collect($result->messages)->firstWhere('direction', MessageDirection::Outbound);
    expect($reply->reviewReplyState)->toBe(ReviewReplyState::Rejected)
        ->and($reply->meta)->toEqual(['policy_violation' => 'OBSCENITY_AND_PROFANITY']);
});

test('an anonymous or rating-only review still maps', function (): void {
    $review = googleReview('r3', inboxTime('10:00')->toIso8601ZuluString(), stars: 'FIVE');
    unset($review['comment']);
    $review['reviewer'] = ['isAnonymous' => true];
    Http::fake(["{$this->api}/*" => Http::response(['reviews' => [$review]])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since);

    expect($result->messages[0]->body)->toBeNull()
        ->and($result->messages[0]->authorName)->toBeNull()
        ->and($result->messages[0]->rating)->toBe(5);
});

test('a review reply in a state Google added later reads as approved on a poll and pending once sent', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Review]);
    $review = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => "{$this->location}/reviews/r1",
        'platform_message_hash' => PlatformIdHash::hash("{$this->location}/reviews/r1"),
    ]);
    $newState = ['comment' => 'Thanks!', 'updateTime' => inboxTime('11:00')->toIso8601ZuluString(), 'reviewReplyState' => 'A_STATE_GOOGLE_ADDS_LATER'];
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1/reply" => Http::response($newState),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => [googleReview('r1', inboxTime('10:00')->toIso8601ZuluString(), $newState)]]),
    ]);

    $polled = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);
    $sent = app(GoogleBusinessInboxDriver::class)->reply($this->account, $review, 'Thanks!');

    expect($polled->messages[1]->reviewReplyState)->toBe(ReviewReplyState::Approved)
        ->and($sent->reviewReplyState)->toBe(ReviewReplyState::Pending);
});

test('a reply puts the review reply and comes back pending', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Review]);
    $review = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => "{$this->location}/reviews/r1",
        'platform_message_hash' => PlatformIdHash::hash("{$this->location}/reviews/r1"),
    ]);
    Http::fake(["{$this->api}/{$this->location}/reviews/r1/reply" => Http::response(['comment' => 'Thanks!', 'updateTime' => inboxTime('12:00')->toIso8601ZuluString(), 'reviewReplyState' => 'PENDING'])]);

    $sent = app(GoogleBusinessInboxDriver::class)->reply($this->account, $review, 'Thanks!');

    expect($sent->platformMessageId)->toBe("{$this->location}/reviews/r1/reply")
        ->and($sent->reviewReplyState)->toBe(ReviewReplyState::Pending);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['comment'] === 'Thanks!');
});

test('a 401 after a live verify keeps the channel connected', function (): void {
    $this->mock(ConnectionVerifier::class)->shouldReceive('verify')->once()->andReturnTrue();
    Http::fake(["{$this->api}/*" => Http::response(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)]);

    expect(fn () => app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since))
        ->toThrow(PlatformUnavailableException::class);
    expect($this->account->fresh()->status)->toBe(Status::Connected);
});

test('a review reply is measured in bytes', function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Review]);
    $review = InboxMessage::factory()->for($conversation, 'conversation')->create();
    $user = $this->account->workspace->owner;

    expect(fn () => ReplyToInboxMessage::execute($review, $user, str_repeat('😀', 1025)))->toThrow(ValidationException::class);
    expect(ReplyToInboxMessage::execute($review, $user, str_repeat('😀', 1024))->body)->toBe(str_repeat('😀', 1024));
});

function pendingGoogleReply(SocialAccount $account, string $id, ?string $updatedAt = null): InboxMessage
{
    $location = 'accounts/123456789/locations/987654321';
    $conversation = InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $account->workspace_id, 'kind' => ConversationKind::Review]);
    $review = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'social_account_id' => $account->id,
        'platform_message_id' => "{$location}/reviews/{$id}",
        'platform_message_hash' => PlatformIdHash::hash("{$location}/reviews/{$id}"),
    ]);

    $reply = InboxMessage::factory()->outbound()->for($conversation, 'conversation')->create([
        'social_account_id' => $account->id,
        'parent_id' => $review->id,
        'root_id' => $review->id,
        'platform_message_id' => "{$location}/reviews/{$id}/reply",
        'platform_message_hash' => PlatformIdHash::hash("{$location}/reviews/{$id}/reply"),
        'review_reply_state' => ReviewReplyState::Pending,
    ]);

    if (filled($updatedAt)) {
        $reply->forceFill(['updated_at' => $updatedAt])->saveQuietly();
    }

    return $reply;
}

test('a review Google answers 404 for does not fail the poll and stays in the inbox', function (): void {
    $gone = pendingGoogleReply($this->account, 'gone');
    pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/gone" => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']], 404),
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(googleReview('r1', inboxTime('10:00', -15)->toIso8601ZuluString(), [
            'comment' => 'Thanks', 'updateTime' => inboxTime('11:00', -15)->toIso8601ZuluString(), 'reviewReplyState' => 'APPROVED',
        ])),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toContain("{$this->location}/reviews/r1/reply")
        ->and($gone->fresh()->removed_at)->toBeNull()
        ->and(InboxMessage::query()->whereKey($gone->root_id)->value('removed_at'))->toBeNull();
});

test('a pending reply Google does not show yet stays pending, never removed', function (): void {
    $reply = pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(googleReview('r1', inboxTime('10:00', -15)->toIso8601ZuluString())),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);

    app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect($reply->fresh()->review_reply_state)->toBe(ReviewReplyState::Pending)
        ->and($reply->fresh()->removed_at)->toBeNull();
});

test('pending replies are rechecked oldest first so none waits forever', function (): void {
    pendingGoogleReply($this->account, 'newest', now()->subMinute()->toDateTimeString());
    foreach (range(1, 50) as $i) {
        pendingGoogleReply($this->account, "old{$i}", now()->subDays(2)->addMinutes($i)->toDateTimeString());
    }
    Http::fake([
        "{$this->api}/{$this->location}/reviews/old*" => fn (Request $request) => Http::response(googleReview(str($request->url())->afterLast('/')->toString(), inboxTime('10:00', -15)->toIso8601ZuluString(), [
            'comment' => 'Thanks', 'updateTime' => inboxTime('11:00', -15)->toIso8601ZuluString(), 'reviewReplyState' => 'PENDING',
        ])),
        "{$this->api}/{$this->location}/reviews/newest" => Http::response(googleReview('newest', inboxTime('10:00', -15)->toIso8601ZuluString(), [
            'comment' => 'Thanks', 'updateTime' => inboxTime('11:00', -15)->toIso8601ZuluString(), 'reviewReplyState' => 'APPROVED',
        ])),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);
    $driver = app(GoogleBusinessInboxDriver::class);

    $driver->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/reviews/newest'));

    $this->travel(1)->minutes();
    $driver->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/reviews/newest'));
});

test('a pending reply whose recheck gets a 404 without a status stays in the inbox', function (): void {
    $gone = pendingGoogleReply($this->account, 'gone');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/gone" => Http::response('<html>Not found</html>', 404),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);

    app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect($gone->fresh()->removed_at)->toBeNull();
});

test('a recheck that fails for another reason is reported and does not fail the poll', function (): void {
    $reply = pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(['error' => ['code' => 503, 'status' => 'UNAVAILABLE']], 503),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (GoogleBusinessPublishException $exception) use (&$reported) {
        $reported[] = $exception;

        return false;
    });

    app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect($reported)->toHaveCount(1)
        ->and($reply->fresh()->removed_at)->toBeNull();
});

test('a failing recheck is reported with its access token redacted', function (): void {
    pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'bad access_token=secret-token']], 400),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);
    Exceptions::fake();

    app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    Exceptions::assertNotReported(fn (Throwable $exception): bool => str_contains($exception->getMessage(), 'secret-token'));
    expect(Exceptions::reported())->not->toBeEmpty();
});

test('a pending reply on an older review is decided by the review list, even when the review cannot be read alone', function (): void {
    $reply = pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']], 404),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => [googleReview('r1', inboxTime('10:00', -15)->toIso8601ZuluString(), [
            'comment' => 'Thank you', 'updateTime' => inboxTime('11:00', -15)->toIso8601ZuluString(), 'reviewReplyState' => 'APPROVED',
        ])]]),
    ]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);
    collect($result->messages)->each(fn ($message) => UpsertInboxMessage::execute($this->account, $message));

    expect($reply->fresh()->review_reply_state)->toBe(ReviewReplyState::Approved)
        ->and($reply->fresh()->removed_at)->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/reviews/r1'));
});

test('a 401 that a live verify fixes reads the reviews with the verified token', function (): void {
    $this->mock(ConnectionVerifier::class)->shouldReceive('verify')->once()->andReturnUsing(function (SocialAccount $account): bool {
        $account->forceFill(['access_token' => 'verified-token'])->save();

        return true;
    });
    Http::fake(["{$this->api}/{$this->location}/reviews*" => Http::sequence()
        ->push(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)
        ->push(['reviews' => [googleReview('r1', inboxTime('10:00')->toIso8601ZuluString())]])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(["{$this->location}/reviews/r1"]);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer verified-token'));
});

test('a reply refused with a 401 that a live verify fixes is put once more with the verified token', function (): void {
    $this->mock(ConnectionVerifier::class)->shouldReceive('verify')->once()->andReturnUsing(function (SocialAccount $account): bool {
        $account->forceFill(['access_token' => 'verified-token'])->save();

        return true;
    });
    $review = pendingGoogleReply($this->account, 'r1')->parent;
    Http::fake(["{$this->api}/{$this->location}/reviews/r1/reply" => Http::sequence()
        ->push(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)
        ->push(['comment' => 'Thanks!', 'updateTime' => inboxTime('12:00')->toIso8601ZuluString(), 'reviewReplyState' => 'PENDING'])]);

    $sent = app(GoogleBusinessInboxDriver::class)->reply($this->account, $review, 'Thanks!');

    expect($sent->platformMessageId)->toBe("{$this->location}/reviews/r1/reply");
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->hasHeader('Authorization', 'Bearer verified-token'));
});

test('a rate limit on a pending reply recheck fails the poll', function (): void {
    pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED']], 429),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);
    Exceptions::fake();

    try {
        app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);
        $this->fail('Expected the rate limit to fail the poll.');
    } catch (GoogleBusinessPublishException $exception) {
        expect($exception->isLimit())->toBeTrue();
    }

    Exceptions::assertNothingReported();
});

test('the review list is read page after page until a page reaches the watermark', function (): void {
    Http::fake(["{$this->api}/{$this->location}/reviews*" => Http::sequence()
        ->push(['reviews' => [googleReview('r3', inboxTime('12:00')->toIso8601ZuluString())], 'nextPageToken' => 'p2'])
        ->push(['reviews' => [googleReview('r2', inboxTime('11:00')->toIso8601ZuluString()), googleReview('r1', inboxDay(-6)->toIso8601ZuluString())], 'nextPageToken' => 'p3'])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(["{$this->location}/reviews/r3", "{$this->location}/reviews/r2"])
        ->and($result->cursor)->toBe(inboxTime('12:00')->toIso8601ZuluString());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'pageToken=p2'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'pageToken=p3'));
});

test('a reply Google refuses fails and can be sent again', function (int $status, string $reason): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $account = SocialAccount::factory()->googleBusiness()->withInboxCommentScopes()->create(['token_expires_at' => now()->addHour()]);
    $review = pendingGoogleReply($account, 'r1')->parent;
    Http::fake(["{$this->api}/{$this->location}/reviews/r1/reply" => Http::response(['error' => ['code' => $status, 'status' => $reason]], $status)]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($review, $account->workspace->owner, 'Thanks!');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($reply->fresh()->canRetry())->toBeTrue();
})->with([
    'review gone' => [404, 'NOT_FOUND'],
    'precondition' => [400, 'FAILED_PRECONDITION'],
    'rate limited' => [429, 'RESOURCE_EXHAUSTED'],
]);

test('a reply to the review own reply is put on the review', function (): void {
    $reply = pendingGoogleReply($this->account, 'r1');
    Http::fake(["{$this->api}/*" => Http::response(['comment' => 'Thanks again', 'updateTime' => inboxTime('12:00')->toIso8601ZuluString()])]);

    $sent = app(GoogleBusinessInboxDriver::class)->reply($this->account, $reply, 'Thanks again');

    expect($sent->platformMessageId)->toBe("{$this->location}/reviews/r1/reply");
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$this->api}/{$this->location}/reviews/r1/reply");
});

test('a channel without a location cannot be polled', function (): void {
    $this->account->update(['meta' => []]);
    Http::fake();

    expect(fn () => app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since))
        ->toThrow(PlatformUnavailableException::class);
    Http::assertNothingSent();
});

test('an expired token is refreshed before the reviews are read', function (): void {
    $this->account->update(['token_expires_at' => now()->subMinute()]);
    $this->mock(ConnectionVerifier::class)->shouldReceive('refreshToken')->atLeast()->once()->andReturnUsing(function (SocialAccount $account): bool {
        $account->forceFill(['access_token' => 'refreshed-token', 'token_expires_at' => now()->addHour()])->save();

        return true;
    });
    Http::fake(["{$this->api}/*" => Http::response(['reviews' => []])]);

    app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/reviews') && $request->hasHeader('Authorization', 'Bearer refreshed-token'));
    Http::assertNotSent(fn (Request $request): bool => ! $request->hasHeader('Authorization', 'Bearer refreshed-token'));
});

test('review media keeps a video with its thumbnail, an image by its thumbnail, and drops an item without one', function (): void {
    $review = googleReview('r1', inboxTime('10:00')->toIso8601ZuluString());
    $review['reviewMediaItems'] = [
        ['thumbnailUrl' => 'https://lh3.example/video-thumb.jpg', 'videoUrl' => 'https://video.example/clip.mp4'],
        ['thumbnailUrl' => 'https://lh3.example/photo.jpg', 'googleUrl' => 'https://photos.example/photo'],
        ['googleUrl' => 'https://photos.example/no-thumb'],
    ];
    Http::fake(["{$this->api}/*" => Http::response(['reviews' => [$review]])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since);

    expect($result->messages[0]->subject->media)->toEqual([
        new IncomingMedia(MediaType::Video, 'https://video.example/clip.mp4', 'https://lh3.example/video-thumb.jpg'),
        IncomingMedia::image('https://lh3.example/photo.jpg'),
    ]);
});

test('a review without its own link or reply dates falls back to the place link, the review time and approved', function (): void {
    $this->account->update(['meta' => [...$this->account->meta, 'maps_uri' => 'https://maps.google.com/?cid=1']]);
    $review = googleReview('r1', inboxTime('10:00')->toIso8601ZuluString(), ['comment' => 'Thanks']);
    unset($review['reviewReplyUrl']);
    Http::fake(["{$this->api}/*" => Http::response(['reviews' => [$review]])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, null, $this->since);

    expect($result->messages[0]->subject->url)->toBe('https://maps.google.com/?cid=1')
        ->and($result->messages[1]->platformCreatedAt->equalTo(inboxTime('10:00')))->toBeTrue()
        ->and($result->messages[1]->reviewReplyState)->toBe(ReviewReplyState::Approved);
});

test('a sent reply Google answers without a state or time is pending as of now', function (): void {
    $this->freezeSecond();
    $review = pendingGoogleReply($this->account, 'r1')->parent;
    Http::fake(["{$this->api}/*" => Http::response(['comment' => 'Thanks!'])]);

    $sent = app(GoogleBusinessInboxDriver::class)->reply($this->account, $review, 'Thanks!');

    expect($sent->reviewReplyState)->toBe(ReviewReplyState::Pending)
        ->and($sent->platformCreatedAt->equalTo(now()))->toBeTrue();
});

test('a pending reply whose review this poll already read is not read again and the review comes once', function (): void {
    pendingGoogleReply($this->account, 'r1');
    Http::fake(["{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => [googleReview('r1', inboxTime('10:00')->toIso8601ZuluString(), ['comment' => 'Thanks', 'reviewReplyState' => 'APPROVED'])]])]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(["{$this->location}/reviews/r1", "{$this->location}/reviews/r1/reply"]);
    Http::assertSentCount(1);
});

test('a poll that only rechecks older pending reviews never moves the cursor back', function (): void {
    pendingGoogleReply($this->account, 'r1');
    Http::fake([
        "{$this->api}/{$this->location}/reviews/r1" => Http::response(googleReview('r1', inboxDay(-15)->toIso8601ZuluString(), ['comment' => 'Thanks', 'reviewReplyState' => 'APPROVED'])),
        "{$this->api}/{$this->location}/reviews*" => Http::response(['reviews' => []]),
    ]);

    $result = app(GoogleBusinessInboxDriver::class)->poll($this->account, ConversationKind::Review, inboxDay(-4)->toIso8601ZuluString(), $this->since);

    expect($result->cursor)->toBe(inboxDay(-4)->toIso8601ZuluString())
        ->and(collect($result->messages)->pluck('platformMessageId')->all())->toContain("{$this->location}/reviews/r1/reply");
});
