<?php

declare(strict_types=1);

test('a sync error is titled by its tab, reviews by their own word, and messages Meta stopped by their own title', function (): void {
    $titles = callTypeScript('lib/app/inbox/notices', 'syncErrorTitleKey', [
        [['kind' => 'comment', 'sync_error' => 'failing'], 'comments'],
        [['kind' => 'review', 'sync_error' => 'failing'], 'comments'],
        [['kind' => 'mention', 'sync_error' => 'permission_missing'], 'mentions'],
        [['kind' => 'direct_message', 'sync_error' => 'failing'], 'messages'],
        [['kind' => 'direct_message', 'sync_error' => 'messages_unavailable'], 'messages'],
    ]);

    expect($titles)->toBe([
        'inbox.sync_error.title_comments',
        'inbox.sync_error.title_reviews',
        'inbox.sync_error.title_mentions',
        'inbox.sync_error.title_messages',
        'inbox.sync_error.messages_unavailable_title',
    ]);
});

test('the ask to reconnect one channel names what it brings back, reviews on a business profile and Bluesky messages apart', function (): void {
    $lines = callTypeScript('lib/app/inbox/notices', 'reconnectLineKey', [
        [['platform' => 'instagram'], 'comments'],
        [['platform' => 'google_business'], 'comments'],
        [['platform' => 'instagram'], 'mentions'],
        [['platform' => 'instagram'], 'message_access'],
        [['platform' => 'bluesky'], 'message_access'],
    ]);

    expect($lines)->toBe([
        'inbox.notices.reconnect_one.comments',
        'inbox.notices.reconnect_one.reviews',
        'inbox.notices.reconnect_one.mentions',
        'inbox.notices.reconnect_one.message_access',
        'inbox.notices.reconnect_one.bluesky_message_access',
    ]);
});

test('each channel gets one notice, a reconnect before any sync error, and each tab asks only for its own access', function (): void {
    $failing = fn (string $kind): array => ['kind' => $kind, 'sync_error' => 'failing', 'last_synced_at' => null];
    $channel = fn (string $id, string $platform, array $attributes): array => [
        'id' => $id,
        'platform' => $platform,
        'kinds' => ['comment'],
        'is_connected' => true,
        'has_inbox_comment_access' => true,
        'mentions' => null,
        'direct_messages' => null,
        'sync_states' => [],
        ...$attributes,
    ];

    $channels = [
        $channel('without-access', 'instagram', [
            'mentions' => ['has_access' => false],
            'direct_messages' => ['has_access' => false],
            'sync_states' => [$failing('comment'), $failing('direct_message')],
        ]),
        $channel('lost-inbox', 'facebook', ['has_inbox_comment_access' => false, 'sync_states' => [$failing('comment')]]),
        $channel('business', 'google_business', ['kinds' => ['review'], 'sync_states' => [$failing('review')]]),
        $channel('disconnected', 'instagram', ['is_connected' => false, 'mentions' => ['has_access' => false]]),
        $channel('threads', 'threads', ['mentions' => ['has_access' => true], 'sync_states' => [$failing('mention')]]),
    ];

    $dismissedNone = ['__function_returning' => false];
    $dismissedAll = ['__function_returning' => true];

    $notices = callTypeScript('lib/app/inbox/notices', 'inboxChannelNotices', [
        [['channels' => $channels, 'tab' => 'comments', 'view' => 'post'], $dismissedNone],
        [['channels' => $channels, 'tab' => 'comments', 'view' => 'post'], $dismissedAll],
        [['channels' => $channels, 'tab' => 'mentions', 'view' => 'list'], $dismissedNone],
        [['channels' => $channels, 'tab' => 'messages', 'view' => 'messages'], $dismissedNone],
        [['channels' => $channels, 'tab' => 'messages', 'view' => 'list'], $dismissedNone],
    ]);

    expect(collect($notices)->map(fn (array $list): array => collect($list)->map(fn (array $notice): string => collect([
        $notice['type'],
        $notice['channel']['id'],
        $notice['reason'] ?? $notice['error']['kind'],
    ])->join(':'))->all())->all())->toBe([
        ['reconnect:lost-inbox:comments', 'reconnect:disconnected:comments', 'sync_error:without-access:comment', 'sync_error:business:review'],
        ['reconnect:lost-inbox:comments', 'reconnect:disconnected:comments'],
        ['reconnect:disconnected:mentions', 'reconnect:without-access:mentions', 'sync_error:threads:mention'],
        ['reconnect:without-access:message_access'],
        ['sync_error:without-access:direct_message'],
    ]);
});
