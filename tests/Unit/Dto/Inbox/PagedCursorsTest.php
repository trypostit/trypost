<?php

declare(strict_types=1);

use App\Dto\Inbox\FacebookTaggedPostsCursor;
use App\Dto\Inbox\MetaDirectMessagesCursor;

test('a caught-up cursor is its watermark', function (): void {
    $cursor = FacebookTaggedPostsCursor::from(inboxWatermarkCursor(inboxTime('10:00')), inboxDay(-30));

    expect($cursor->watermark->toIso8601String())->toBe(inboxTime('10:00')->toIso8601String())
        ->and($cursor->after)->toBeNull()
        ->and($cursor->isResuming())->toBeFalse();
});

test('no cursor reads back to the backfill start', function (): void {
    expect(FacebookTaggedPostsCursor::from(null, inboxDay(-30))->watermark->toDateString())->toBe(inboxDay(-30)->toDateString());
});

test('a stored page cursor resumes there and keeps the newest time', function (): void {
    $cursor = FacebookTaggedPostsCursor::from((string) json_encode(['watermark' => inboxTime('10:00')->toIso8601String(), 'after' => 12345, 'newest' => inboxTime('11:00')->toIso8601String()]), inboxDay(-30));

    expect($cursor->after)->toBe('12345')
        ->and($cursor->newest->toIso8601String())->toBe(inboxTime('11:00')->toIso8601String());
});

test('a read ends at its page while pages remain and at the newest time once caught up', function (): void {
    $cursor = FacebookTaggedPostsCursor::from(inboxWatermarkCursor(inboxTime('10:00')), inboxDay(-30));
    $newest = inboxTime('11:00');

    expect(json_decode($cursor->endedAt('page-2', $newest)->toString(), true))->toEqual(['watermark' => inboxTime('10:00')->toIso8601String(), 'after' => 'page-2', 'newest' => inboxTime('11:00')->toIso8601String()])
        ->and($cursor->endedAt(null, $newest)->toString())->toBe(inboxWatermarkCursor(inboxTime('11:00')))
        ->and($cursor->endedAt(null, $cursor->newest)->toString())->toBe(inboxWatermarkCursor(inboxTime('10:00')));
});

test('a direct message cursor stopped inside a page keeps the time each conversation it read whole had', function (): void {
    $cursor = MetaDirectMessagesCursor::resumeAt(inboxTime('10:00'), null, inboxTime('10:00'), [], ['conv-1' => inboxTime('11:00')->toIso8601String()])->toString();

    expect(MetaDirectMessagesCursor::from($cursor, inboxDay(-30))->seen)->toBe(['conv-1' => inboxTime('11:00')->toIso8601String()])
        ->and(json_decode($cursor, true))->not->toHaveKey('done');
});

test('a direct message cursor with nothing left to resume is caught up', function (): void {
    $cursor = MetaDirectMessagesCursor::from(inboxWatermarkCursor(inboxTime('10:00')), inboxDay(-30));

    expect($cursor->isResuming())->toBeFalse()
        ->and($cursor->toString())->toBe(inboxWatermarkCursor(inboxTime('10:00')));
});
