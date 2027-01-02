<?php

declare(strict_types=1);

function inboxDirectMessage(array $attributes = []): array
{
    return [
        'id' => 'm',
        'direction' => 'inbound',
        'sent_by' => null,
        'body' => null,
        'media' => [],
        'content' => null,
        'removed_at' => null,
        'has_pending_media' => false,
        'platform_created_at' => now('UTC')->subHour()->toIso8601String(),
        ...$attributes,
    ];
}

test('a direct message reads as unavailable only when it shows nothing Meta delivered', function (): void {
    $messages = [
        'removed' => inboxDirectMessage(['removed_at' => now('UTC')->toIso8601String()]),
        'pending media' => inboxDirectMessage(['has_pending_media' => true]),
        'empty' => inboxDirectMessage(),
        'unsupported' => inboxDirectMessage(['body' => 'hi', 'content' => ['type' => 'unsupported']]),
        'share without preview or link' => inboxDirectMessage(['content' => ['type' => 'shared_post', 'url' => '']]),
        'share with a link' => inboxDirectMessage(['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc/']]),
        'share with a title' => inboxDirectMessage(['content' => ['type' => 'shared_post', 'url' => '', 'title' => 'A post']]),
        'story' => inboxDirectMessage(['content' => ['type' => 'story_mention', 'url' => 'https://a.test/story']]),
        'text' => inboxDirectMessage(['body' => 'hello']),
        'media' => inboxDirectMessage(['media' => [['type' => 'image', 'url' => 'https://a.test/a.png']]]),
    ];

    $unavailable = callTypeScript('lib/app/inbox/directMessages', 'isUnavailableMessage', collect($messages)->map(fn (array $message): array => [$message])->values()->all());

    expect(collect($messages)->keys()->combine($unavailable)->all())->toBe([
        'removed' => false,
        'pending media' => false,
        'empty' => true,
        'unsupported' => true,
        'share without preview or link' => true,
        'share with a link' => false,
        'share with a title' => false,
        'story' => false,
        'text' => false,
        'media' => false,
    ]);
});

test('a direct message without text is previewed by what it holds, an unavailable one as each Meta app names it', function (): void {
    $keys = callTypeScript('lib/app/inbox/directMessages', 'directMessagePreviewKey', [
        [inboxDirectMessage(['removed_at' => now('UTC')->toIso8601String()]), 'instagram'],
        [inboxDirectMessage(), 'instagram'],
        [inboxDirectMessage(), 'facebook'],
        [inboxDirectMessage(['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc/']]), 'instagram'],
        [inboxDirectMessage(['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/reel/abc/']]), 'instagram'],
        [inboxDirectMessage(['content' => ['type' => 'story_reply', 'url' => 'https://a.test/story']]), 'instagram'],
        [inboxDirectMessage(['content' => ['type' => 'story_mention', 'url' => 'https://a.test/story']]), 'instagram'],
        [inboxDirectMessage(['body' => ' https://a.test/x ']), 'instagram'],
        [inboxDirectMessage(['media' => [['type' => 'image', 'url' => 'https://a.test/a.png']]]), 'instagram'],
        [inboxDirectMessage(['has_pending_media' => true]), 'instagram'],
    ]);

    expect($keys)->toBe([
        'inbox.direct_messages.removed',
        'inbox.direct_messages.content.unavailable_title',
        'inbox.direct_messages.content.expired_title',
        'inbox.direct_messages.content.shared_post',
        'inbox.direct_messages.content.shared_reel',
        'inbox.direct_messages.content.story_reply',
        'inbox.direct_messages.content.story_mention',
        'inbox.direct_messages.shared_link',
        'inbox.direct_messages.attachment',
        'inbox.direct_messages.attachment',
    ]);
});

test('a shared post is a reel by its video thumbnail or a reel path', function (): void {
    $reels = callTypeScript('lib/app/inbox/directMessages', 'isSharedReel', [
        [['type' => 'shared_post', 'url' => 'https://www.instagram.com/reels/abc/']],
        [['type' => 'shared_post', 'url' => 'https://www.instagram.com/reel/abc/']],
        [['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc/', 'thumbnail_type' => 'video']],
        [['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/reels-of-the-week/']],
        [['type' => 'shared_post', 'url' => 'not a url']],
        [['type' => 'story_reply', 'url' => 'https://www.instagram.com/reel/abc/']],
    ]);

    expect($reels)->toBe([true, true, true, false, false, false]);
});

test('a run of messages breaks on a gap of five minutes, another direction, another sender or an undated message', function (): void {
    $start = now('UTC')->subHour();
    $at = fn (int $seconds): string => $start->addSeconds($seconds)->toIso8601String();
    $paulo = ['id' => 'paulo'];
    $ana = ['id' => 'ana'];

    $messages = [
        inboxDirectMessage(['id' => 'a', 'platform_created_at' => $at(0)]),
        inboxDirectMessage(['id' => 'b', 'platform_created_at' => $at(299)]),
        inboxDirectMessage(['id' => 'c', 'platform_created_at' => $at(599)]),
        inboxDirectMessage(['id' => 'd', 'direction' => 'outbound', 'sent_by' => $paulo, 'platform_created_at' => $at(600)]),
        inboxDirectMessage(['id' => 'e', 'direction' => 'outbound', 'sent_by' => $ana, 'platform_created_at' => $at(610)]),
        inboxDirectMessage(['id' => 'f', 'direction' => 'outbound', 'sent_by' => $ana, 'platform_created_at' => null]),
        inboxDirectMessage(['id' => 'g', 'direction' => 'outbound', 'sent_by' => $ana, 'platform_created_at' => $at(620)]),
    ];

    $indexes = collect($messages)->keys()->map(fn (int $index): array => [$messages, $index])->all();

    expect(callTypeScript('lib/app/inbox/directMessages', 'startsRun', $indexes))->toBe([true, false, true, true, true, true, true])
        ->and(callTypeScript('lib/app/inbox/directMessages', 'endsRun', $indexes))->toBe([false, true, true, true, true, true, true]);
});

test('a participant is named by name, then handle, then the network, and handled with an @ only when there is a handle', function (): void {
    $conversations = [
        [['participant' => ['name' => 'Maria', 'username' => 'maria'], 'channel' => ['platform' => 'instagram']]],
        [['participant' => ['name' => null, 'username' => 'maria'], 'channel' => ['platform' => 'instagram']]],
        [['participant' => ['name' => 'Maria', 'username' => null], 'channel' => ['platform' => 'facebook']]],
        [['participant' => ['name' => null, 'username' => null], 'channel' => ['platform' => 'facebook']]],
    ];

    expect(callTypeScript('lib/app/inbox/directMessages', 'participantName', $conversations))->toBe(['Maria', 'maria', 'Maria', 'Facebook'])
        ->and(callTypeScript('lib/app/inbox/directMessages', 'participantHandle', $conversations))->toBe(['@maria', '@maria', 'Maria', 'Facebook']);
});

test('a thread reads oldest first, messages made at the same moment by their id', function (): void {
    $earlier = now('UTC')->subHour()->toIso8601String();
    $later = now('UTC')->subMinute()->toIso8601String();

    $sorted = callTypeScript('lib/app/inbox/directMessages', 'directMessagesOldestFirst', [[[
        inboxDirectMessage(['id' => 'c', 'platform_created_at' => $later]),
        inboxDirectMessage(['id' => 'b', 'platform_created_at' => $earlier]),
        inboxDirectMessage(['id' => 'a', 'platform_created_at' => $earlier]),
        inboxDirectMessage(['id' => 'd', 'platform_created_at' => null]),
    ]]]);

    expect(collect($sorted[0])->pluck('id')->all())->toBe(['d', 'a', 'b', 'c']);
});
