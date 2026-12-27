<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

/**
 * A Bluesky comment or mention poll reads two feeds dated by different
 * clocks: notifications by the time the AppView indexed them, the channel's
 * own records by the time its client wrote them. Each keeps its own place,
 * so an own reply dated ahead never moves the notifications past one the
 * AppView has not indexed yet.
 */
final readonly class BlueskyFeedCursor
{
    public function __construct(
        public ResumableCursor $notifications,
        public ResumableCursor $records,
    ) {}

    public static function from(?string $cursor): self
    {
        $place = (array) json_decode((string) $cursor, true);

        return new self(
            ResumableCursor::from(data_get($place, 'notifications')),
            ResumableCursor::from(data_get($place, 'records')),
        );
    }

    public function next(BlueskyFeedRead $notifications, BlueskyFeedRead $records): ?string
    {
        $notificationsPlace = $notifications->next();
        $recordsPlace = $records->next();

        if (blank($notificationsPlace) && blank($recordsPlace)) {
            return null;
        }

        return (string) json_encode(['notifications' => $notificationsPlace, 'records' => $recordsPlace]);
    }
}
