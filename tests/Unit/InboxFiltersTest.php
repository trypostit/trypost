<?php

declare(strict_types=1);

function inboxLibFilters(array $filters = []): array
{
    return [
        'channels' => [],
        'status' => 'all',
        'sort' => 'unanswered_first',
        'range' => '7d',
        'tab' => 'comments',
        'posts' => 'commented',
        ...$filters,
    ];
}

test('the inbox counts as filtered by its channels, status, sort or range only', function (): void {
    $filtered = callTypeScript('lib/app/inbox/filters', 'isInboxFiltered', [
        [inboxLibFilters()],
        [inboxLibFilters(['channels' => ['a']])],
        [inboxLibFilters(['status' => 'resolved'])],
        [inboxLibFilters(['sort' => 'newest'])],
        [inboxLibFilters(['range' => '30d'])],
        [inboxLibFilters(['tab' => 'messages', 'posts' => 'all', 'channel' => 'a'])],
    ]);

    expect($filtered)->toBe([false, true, true, true, true, false]);
});

test('reset clears the filter menu and keeps the tab, the channel page and all posts', function (): void {
    $reset = callTypeScript('lib/app/inbox/filters', 'resetInboxFilters', [[inboxLibFilters([
        'channels' => ['a'],
        'status' => 'resolved',
        'sort' => 'oldest',
        'range' => '30d',
        'tab' => 'mentions',
        'posts' => 'all',
        'channel' => 'page',
    ])]]);

    expect($reset[0])->toEqual(inboxLibFilters(['tab' => 'mentions', 'posts' => 'all', 'channel' => 'page']));
});

test('a post card is the same card by its conversation, or by its post while one side has no conversation', function (): void {
    $same = callTypeScript('lib/app/inbox/filters', 'isSamePostCard', [
        [['id' => 'a', 'post_id' => 'p'], ['id' => 'a', 'post_id' => 'q']],
        [['id' => 'a', 'post_id' => 'p'], ['id' => 'b', 'post_id' => 'p']],
        [['id' => null, 'post_id' => 'p'], ['id' => 'a', 'post_id' => 'p']],
        [['id' => 'a', 'post_id' => 'p'], ['id' => null, 'post_id' => 'p']],
        [['id' => null, 'post_id' => 'p'], ['id' => null, 'post_id' => 'q']],
        [['id' => null, 'post_id' => null], ['id' => null, 'post_id' => null]],
        [['id' => 'a', 'post_id' => 'p'], null],
    ]);

    $keys = callTypeScript('lib/app/inbox/filters', 'postCardKey', [
        [['id' => 'a', 'post_id' => 'p']],
        [['id' => null, 'post_id' => 'p']],
    ]);

    expect($same)->toBe([true, false, true, true, false, false, false])
        ->and($keys)->toBe(['a', 'post-p']);
});
