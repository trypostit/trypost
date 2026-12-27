<?php

declare(strict_types=1);

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;

function fullyPopulatedIncomingMessage(bool $hidden, int $rating, bool $contentTypeReported): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Review,
        subject: new IncomingSubject(
            platformId: 'subject-1',
            text: 'Launch day',
            media: [['type' => 'video', 'url' => 'https://cdn.example/v.mp4', 'thumbnail_url' => 'https://cdn.example/v.jpg']],
            url: 'https://example.com/p/1',
            publishedAt: inboxTime('09:00', -2),
            remoteId: 'remote-1',
            meta: ['location' => 'Main street'],
            participantName: 'Ana Fan',
            participantUsername: 'ana.fan',
            participantAvatarUrl: 'https://cdn.example/ana.jpg',
            publication: new DiscoveredPublication(
                providerPostId: 'remote-1',
                publishedAt: inboxTime('09:00', -2),
                contentType: PublicationContentType::Video,
                providerContentType: 'REELS',
                permalink: 'https://example.com/p/1',
                excerpt: 'Launch day',
                previewMetadata: ['thumbnail_url' => 'https://cdn.example/v.jpg'],
                providerMetadata: ['views' => 10],
                contentTypeReported: $contentTypeReported,
            ),
        ),
        platformMessageId: 'message-1',
        platformParentId: 'parent-1',
        direction: MessageDirection::Outbound,
        authorPlatformId: 'author-1',
        authorName: 'Ana Fan',
        authorUsername: 'ana.fan',
        authorAvatarUrl: 'https://cdn.example/ana.jpg',
        body: 'Thanks!',
        media: [['type' => 'image', 'url' => 'https://cdn.example/1.jpg']],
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

test('a parked message comes back from its stored payload with every field it carried', function (bool $hidden, int $rating, bool $contentTypeReported) {
    $message = fullyPopulatedIncomingMessage($hidden, $rating, $contentTypeReported);
    $payload = json_decode(json_encode($message->toArray()), true);

    expect(IncomingMessage::fromArray($payload)->toArray())->toBe($message->toArray());
})->with([
    'hidden, rated, type reported' => [true, 5, true],
    'not hidden, zero rating, type not reported' => [false, 0, false],
]);

test('a parked message whose read did not say whether it is hidden keeps not saying', function () {
    $message = new IncomingMessage(...[...get_object_vars(fullyPopulatedIncomingMessage(true, 5, true)), 'hidden' => null, 'rating' => null, 'observedAt' => null, 'reviewReplyState' => null]);

    $restored = IncomingMessage::fromArray(json_decode(json_encode($message->toArray()), true));

    expect($restored->hidden)->toBeNull()
        ->and($restored->rating)->toBeNull()
        ->and($restored->observedAt)->toBeNull()
        ->and($restored->reviewReplyState)->toBeNull();
});
