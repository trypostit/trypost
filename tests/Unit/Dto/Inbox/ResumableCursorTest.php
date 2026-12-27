<?php

declare(strict_types=1);

use App\Dto\Inbox\ResumableCursor;

test('a caught-up cursor is its watermark', function () {
    $cursor = ResumableCursor::from(inboxWatermark(inboxTime('10:00')));

    expect($cursor->watermark?->toIso8601String())->toBe(inboxTime('10:00')->toIso8601String())
        ->and($cursor->after)->toBeNull()
        ->and($cursor->stopAt(inboxDay(-30))->toIso8601String())->toBe(inboxTime('10:00')->toIso8601String());
});

test('no cursor stops at the backfill start', function () {
    expect(ResumableCursor::from(null)->stopAt(inboxDay(-30))->toDateString())->toBe(inboxDay(-30)->toDateString());
});

test('a stored page cursor resumes there and keeps the newest time', function () {
    $cursor = ResumableCursor::from((string) json_encode(['watermark' => inboxTime('10:00')->toIso8601String(), 'after' => 12345, 'newest' => inboxTime('11:00')->toIso8601String()]));

    expect($cursor->after)->toBe('12345')
        ->and($cursor->newest?->toIso8601String())->toBe(inboxTime('11:00')->toIso8601String());
});

test('the next cursor is the page while pages remain and the newest time once caught up', function () {
    $cursor = ResumableCursor::from(inboxWatermark(inboxTime('10:00')));
    $newest = inboxTime('11:00');

    expect(json_decode((string) $cursor->next('page-2', $newest), true))->toEqual(['watermark' => inboxTime('10:00')->toIso8601String(), 'after' => 'page-2', 'newest' => inboxTime('11:00')->toIso8601String()])
        ->and($cursor->next(null, $newest))->toBe(inboxWatermark(inboxTime('11:00')))
        ->and($cursor->next(null, null))->toBe(inboxWatermark(inboxTime('10:00')))
        ->and(ResumableCursor::from(null)->next(null, null))->toBeNull();
});

test('a cursor stopped inside a page keeps the time each conversation it read whole had', function () {
    $cursor = ResumableCursor::from(inboxWatermark(inboxTime('10:00')))->next(null, null, [], ['conv-1' => inboxTime('11:00')->toIso8601String()]);

    expect(ResumableCursor::from($cursor)->seen)->toBe(['conv-1' => inboxTime('11:00')->toIso8601String()])
        ->and(json_decode((string) $cursor, true))->not->toHaveKey('done');
});
