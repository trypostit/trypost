<?php

declare(strict_types=1);

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\ReplyTarget\BlueskyReplyTarget;
use App\Dto\Inbox\ReplyTarget\FacebookReplyTarget;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;

function fullyPopulatedIncomingSubject(bool $contentTypeReported): IncomingSubject
{
    return IncomingSubject::fromArray([
        'platform_id' => 'subject-1',
        'text' => 'Launch day',
        'media' => [['type' => 'video', 'url' => 'https://cdn.example/v.mp4', 'thumbnail_url' => 'https://cdn.example/v.jpg']],
        'url' => 'https://example.com/p/1',
        'published_at' => inboxTime('09:00', -2)->toIso8601String(),
        'remote_id' => 'remote-1',
        'reply_target' => ['network' => 'bluesky', 'cid' => 'bafy'],
        'participant' => (new IncomingParticipant('Ana Fan', 'ana.fan', 'https://cdn.example/ana.jpg'))->toArray(),
        'publication' => (new DiscoveredPublication(
            providerPostId: 'remote-1',
            publishedAt: inboxTime('09:00', -2),
            contentType: PublicationContentType::Video,
            providerContentType: 'REELS',
            permalink: 'https://example.com/p/1',
            excerpt: 'Launch day',
            previewMetadata: ['thumbnail_url' => 'https://cdn.example/v.jpg'],
            providerMetadata: ['views' => 10],
            contentTypeReported: $contentTypeReported,
        ))->toArray(),
    ]);
}

function fullyPopulatedIncomingMessage(bool $hidden, int $rating, bool $contentTypeReported): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Review,
        subject: fullyPopulatedIncomingSubject($contentTypeReported),
        platformMessageId: 'message-1',
        platformParentId: 'parent-1',
        direction: MessageDirection::Outbound,
        authorPlatformId: 'author-1',
        authorName: 'Ana Fan',
        authorUsername: 'ana.fan',
        authorAvatarUrl: 'https://cdn.example/ana.jpg',
        body: 'Thanks!',
        media: [IncomingMedia::image('https://cdn.example/1.jpg')],
        platformUrl: 'https://example.com/c/1',
        platformCreatedAt: inboxTime('10:00', -1),
        meta: ['reactions' => [['emoji' => '❤️']]],
        rating: $rating,
        removed: true,
        reviewReplyState: ReviewReplyState::Rejected,
        observedAt: inboxTime('10:05', -1),
        hidden: $hidden,
    );
}

test('a parked message comes back from its stored payload with every field it carried', function (bool $hidden, int $rating, bool $contentTypeReported): void {
    $message = fullyPopulatedIncomingMessage($hidden, $rating, $contentTypeReported);
    $payload = json_decode(json_encode($message->toArray()), true);

    expect(IncomingMessage::fromArray($payload)->toArray())->toBe($message->toArray());
})->with([
    'hidden, rated, type reported' => [true, 5, true],
    'not hidden, zero rating, type not reported' => [false, 0, false],
]);

test('a parked message whose read did not say whether it is hidden keeps not saying', function (): void {
    $message = new IncomingMessage(...[...get_object_vars(fullyPopulatedIncomingMessage(true, 5, true)), 'hidden' => null, 'rating' => null, 'observedAt' => null, 'reviewReplyState' => null]);

    $restored = IncomingMessage::fromArray(json_decode(json_encode($message->toArray()), true));

    expect($restored->hidden)->toBeNull()
        ->and($restored->rating)->toBeNull()
        ->and($restored->observedAt)->toBeNull()
        ->and($restored->reviewReplyState)->toBeNull();
});

test('each kind of subject comes back from its stored payload as it was built', function (IncomingSubject $subject): void {
    $payload = json_decode(json_encode($subject->toArray()), true);

    expect(IncomingSubject::fromArray($payload)->toArray())->toBe($subject->toArray());
})->with([
    'named' => fn () => IncomingSubject::named('subject-1'),
    'channel post id' => fn () => IncomingSubject::channelPostId('post-1'),
    'channel post' => fn () => IncomingSubject::channelPost('at://did:plc:me/app.bsky.feed.post/p1', 'Launch day', [], 'https://bsky.app/p1', inboxTime('09:00', -2), 'p1')->withReplyTarget(new BlueskyReplyTarget('bafy')),
    'channel publication' => fn () => IncomingSubject::channelPublication(new DiscoveredPublication('post-1', inboxTime('09:00', -2), PublicationContentType::Image, excerpt: 'Launch day', previewMetadata: ['thumbnail_url' => 'https://cdn.example/t.jpg'])),
    'someone else\'s post' => fn () => IncomingSubject::post('post-2', 'Look @me', [], 'https://example.com/p/2', inboxTime('09:00', -1), new IncomingParticipant('Ana Fan', 'ana.fan', null)),
    'unread post' => fn () => IncomingSubject::unreadPost('post-3', new IncomingParticipant('ana.fan', 'ana.fan', null)),
    'direct conversation' => fn () => IncomingSubject::directConversation('igsid-1', new IncomingParticipant('Ana Fan', 'ana.fan', 'https://cdn.example/ana.jpg'), null)->withReplyTarget(new FacebookReplyTarget('t1')),
]);
