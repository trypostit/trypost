<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;

/**
 * A Bluesky comment or mention poll reads two feeds dated by different
 * clocks: notifications by the time the AppView indexed them, the channel's
 * own records by the time its client wrote them. Each keeps its own place,
 * so an own reply dated ahead never moves the notifications past one the
 * AppView has not indexed yet.
 */
final readonly class BlueskyFeedCursor implements PagedCursor
{
    public function __construct(
        public BlueskyNotificationsCursor $notifications,
        public BlueskyRecordsCursor $records,
    ) {}

    public static function from(?string $stored, CarbonImmutable $since): self
    {
        $place = (array) json_decode((string) $stored, true);

        return new self(
            BlueskyNotificationsCursor::from(data_get($place, 'notifications'), $since),
            BlueskyRecordsCursor::from(data_get($place, 'records'), $since),
        );
    }

    public function isResuming(): bool
    {
        if ($this->notifications->isResuming()) {
            return true;
        }

        return $this->records->isResuming();
    }

    public function toString(): string
    {
        return (string) json_encode([
            'notifications' => $this->notifications->toString(),
            'records' => $this->records->toString(),
        ]);
    }
}
