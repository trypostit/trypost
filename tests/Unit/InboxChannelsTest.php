<?php

declare(strict_types=1);

function inboxLibChannel(string $id, string $platform, array $attributes = []): array
{
    return [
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
}

test('a selection is review only when every channel in it has reviews and no comments', function (): void {
    $reviews = inboxLibChannel('reviews', 'google_business', ['kinds' => ['review']]);
    $comments = inboxLibChannel('comments', 'instagram');
    $both = inboxLibChannel('both', 'google_business', ['kinds' => ['review', 'comment']]);
    $channels = [$reviews, $comments, $both];

    $reviewOnly = callTypeScript('lib/app/inbox/channels', 'isReviewOnly', [
        [$channels, []],
        [$channels, ['reviews']],
        [$channels, ['reviews', 'comments']],
        [$channels, ['both']],
        [$channels, ['missing']],
        [[], []],
        [[$reviews], []],
    ]);

    expect($reviewOnly)->toBe([false, true, false, false, false, false, true]);
});

test('a selection has a platform only when every selected channel is on the same one', function (): void {
    $channels = [
        inboxLibChannel('ig-1', 'instagram'),
        inboxLibChannel('ig-2', 'instagram'),
        inboxLibChannel('fb', 'facebook'),
    ];

    $platforms = callTypeScript('lib/app/inbox/channels', 'scopePlatform', [
        [$channels, ['ig-1']],
        [$channels, ['ig-1', 'ig-2']],
        [$channels, ['ig-1', 'fb']],
        [$channels, []],
        [$channels, ['missing']],
    ]);

    expect($platforms)->toBe(['instagram', 'instagram', null, null, null]);
});

test('a tab shows the sync error of its own kind, reviews on comments, and none for a channel the tab leaves out', function (): void {
    $reviewError = ['kind' => 'review', 'sync_error' => 'failing', 'last_synced_at' => null];
    $mentionError = ['kind' => 'mention', 'sync_error' => 'failing', 'last_synced_at' => null];
    $messageError = ['kind' => 'direct_message', 'sync_error' => 'messages_unavailable', 'last_synced_at' => null];
    $cleared = ['kind' => 'comment', 'sync_error' => null, 'last_synced_at' => null];

    $errors = callTypeScript('lib/app/inbox/channels', 'syncErrorInTab', [
        [inboxLibChannel('gbp', 'google_business', ['sync_states' => [$cleared, $reviewError]]), 'comments'],
        [inboxLibChannel('fb', 'facebook', ['sync_states' => [$mentionError]]), 'mentions'],
        [inboxLibChannel('ig', 'instagram', ['mentions' => ['has_access' => true], 'sync_states' => [$mentionError]]), 'mentions'],
        [inboxLibChannel('ig', 'instagram', ['direct_messages' => ['has_access' => true], 'sync_states' => [$reviewError, $messageError]]), 'messages'],
        [inboxLibChannel('ig', 'instagram', ['sync_states' => [$cleared]]), 'comments'],
        [inboxLibChannel('ig', 'instagram', ['sync_states' => null]), 'comments'],
    ]);

    expect($errors)->toBe([$reviewError, null, $mentionError, $messageError, null, null]);
});
