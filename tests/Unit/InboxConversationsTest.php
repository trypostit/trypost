<?php

declare(strict_types=1);

test('the open post or conversation lends its numbers to its own card only, keeping what the open one did not send', function (): void {
    $then = now('UTC')->subDay()->toIso8601String();
    $now = now('UTC')->toIso8601String();
    $counts = fn (int $open, int $inbound, ?int $answered = null): array => [
        'open_count' => $open,
        'inbound_count' => $inbound,
        'answered_count' => $answered,
        'last_message_at' => $then,
        'last_inbound_at' => $then,
    ];

    $commented = ['id' => 'post-conversation', 'post_id' => 'commented-post', 'kind' => 'comment', ...$counts(3, 5, 2)];
    $uncommented = ['id' => null, 'post_id' => 'quiet-post', 'kind' => 'comment', ...$counts(0, 0, 0)];
    $direct = ['id' => 'direct', 'post_id' => null, 'kind' => 'direct_message', 'last_message' => ['id' => 'kept'], ...$counts(1, 1, 0)];
    $cards = [$commented, $uncommented, $direct];

    $older = ['id' => 'older', 'platform_created_at' => now('UTC')->subHour()->toIso8601String()];
    $newest = ['id' => 'newest', 'platform_created_at' => now('UTC')->subMinute()->toIso8601String()];

    $read = fn (array $card, int $open, int $inbound, ?int $answered): array => [
        ...$card,
        'open_count' => $open,
        'inbound_count' => $inbound,
        'answered_count' => $answered,
        'last_message_at' => $now,
        'last_inbound_at' => $now,
    ];

    $results = callTypeScript('lib/app/inbox/conversations', 'withOpenConversation', [
        [$cards, $read($commented, 0, 6, null), []],
        [$cards, $read($uncommented, 1, 1, 0), []],
        [$cards, $read($direct, 0, 2, 2), [$newest, $older]],
        [$cards, $read($direct, 0, 2, 2), []],
        [$cards, null, [$newest]],
    ]);

    $summary = fn (array $card): array => collect($card)->only(['open_count', 'inbound_count', 'answered_count', 'last_message_at'])->all()
        + ['last_message' => data_get($card, 'last_message.id')];

    expect(collect($results)->map(fn (array $list): array => collect($list)->map($summary)->all())->all())->toBe([
        [
            ['open_count' => 0, 'inbound_count' => 6, 'answered_count' => 2, 'last_message_at' => $now, 'last_message' => null],
            $summary($uncommented),
            $summary($direct),
        ],
        [
            $summary($commented),
            ['open_count' => 1, 'inbound_count' => 1, 'answered_count' => 0, 'last_message_at' => $now, 'last_message' => null],
            $summary($direct),
        ],
        [
            $summary($commented),
            $summary($uncommented),
            ['open_count' => 0, 'inbound_count' => 2, 'answered_count' => 2, 'last_message_at' => $now, 'last_message' => 'newest'],
        ],
        [
            $summary($commented),
            $summary($uncommented),
            ['open_count' => 0, 'inbound_count' => 2, 'answered_count' => 2, 'last_message_at' => $now, 'last_message' => 'kept'],
        ],
        [$summary($commented), $summary($uncommented), $summary($direct)],
    ]);
});
