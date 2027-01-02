<?php

declare(strict_types=1);

function inboxThreadMessage(string $id, ?string $parentId, ?string $rootId, ?string $createdAt): array
{
    return [
        'id' => $id,
        'parent_id' => $parentId,
        'root_id' => $rootId,
        'platform_created_at' => $createdAt,
        'direction' => 'inbound',
        'author' => ['name' => null, 'username' => null],
    ];
}

test('a comment thread puts the root first and every reply under it oldest first, a reply without a root under its parent', function (): void {
    $at = fn (int $minutes): string => now('UTC')->subHour()->addMinutes($minutes)->toIso8601String();

    $root = inboxThreadMessage('root', null, null, $at(0));
    $root['thread'] = [
        inboxThreadMessage('late', 'root', 'root', $at(30)),
        inboxThreadMessage('nested', 'late', 'root', $at(10)),
        inboxThreadMessage('rootless', 'root', null, $at(20)),
        inboxThreadMessage('undated', 'root', 'root', null),
    ];

    $orphan = inboxThreadMessage('orphan', 'parent', 'parent', $at(5));
    $orphan['thread'] = [inboxThreadMessage('parent', null, null, $at(0))];

    $threads = callTypeScript('lib/app/inbox/threads', 'threadFromTree', [[$root], [$orphan]]);

    expect(collect($threads)->map(fn (array $thread): array => [
        'root' => $thread['root']['id'],
        'messages' => collect($thread['messages'])->pluck('id')->all(),
    ])->all())->toBe([
        ['root' => 'root', 'messages' => ['root', 'undated', 'nested', 'rootless', 'late']],
        ['root' => 'orphan', 'messages' => ['orphan']],
    ]);
});

test('messages sort by when they were made, an undated one first', function (): void {
    $earlier = now('UTC')->subHour()->toIso8601String();
    $later = now('UTC')->subMinute()->toIso8601String();

    $order = callTypeScript('lib/app/inbox/threads', 'byCreatedAt', [
        [['platform_created_at' => null], ['platform_created_at' => null]],
        [['platform_created_at' => null], ['platform_created_at' => $earlier]],
        [['platform_created_at' => $earlier], ['platform_created_at' => null]],
        [['platform_created_at' => $earlier], ['platform_created_at' => $earlier]],
    ]);

    expect($order)->toBe([0, -1, 1, 0])
        ->and(callTypeScript('lib/app/inbox/threads', 'byCreatedAt', [
            [['platform_created_at' => $earlier], ['platform_created_at' => $later]],
        ])[0])->toBeLessThan(0);
});

test('the answered count takes the server number capped at the comments received, else counts what is not open', function (): void {
    $counts = callTypeScript('lib/app/inbox/threads', 'answeredCount', [
        [['inbound_count' => 5, 'open_count' => 2]],
        [['inbound_count' => 2, 'open_count' => 5]],
        [['inbound_count' => 3, 'open_count' => 0, 'answered_count' => 7]],
        [['inbound_count' => 3, 'open_count' => 2, 'answered_count' => 0]],
        [['inbound_count' => 3, 'open_count' => 2, 'answered_count' => null]],
    ]);

    expect($counts)->toBe([3, 0, 3, 0, 1]);
});

test('the answered percentage is complete with nothing to answer and stays between 0 and 100', function (): void {
    $percentages = callTypeScript('lib/app/inbox/threads', 'answeredPercentage', [
        [0, 0],
        [3, -1],
        [5, 4],
        [-2, 4],
        [1, 3],
        [2, 3],
    ]);

    expect($percentages)->toBe([100, 100, 100, 0, 33, 67]);
});

test('a comment author is named by name, then handle, then the network', function (): void {
    $names = callTypeScript('lib/app/inbox/threads', 'inboxAuthorName', [
        [['author' => ['name' => 'Maria', 'username' => 'maria']], 'instagram'],
        [['author' => ['name' => '', 'username' => 'maria']], 'instagram'],
        [['author' => ['name' => null, 'username' => null]], 'instagram'],
    ]);

    expect($names)->toBe(['Maria', 'maria', 'Instagram']);
});
