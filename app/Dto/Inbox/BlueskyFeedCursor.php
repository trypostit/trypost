<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

/**
 * A Bluesky comment or mention poll reads two feeds dated by different
 * clocks: notifications by the time the AppView indexed them, the channel's
 * own records by the time its client wrote them. Each keeps its own place,
 * so an own reply dated ahead never moves the notifications past one the
 * AppView has not indexed yet. A plain time (stored before) starts both.
 */
final readonly class BlueskyFeedCursor
{
    public function __construct(
        public ResumableCursor $notifications,
        public ResumableCursor $records,
    ) {}

    public static function from(?string $cursor): self
    {
        $decoded = json_decode((string) $cursor, true);

        if (is_array($decoded) && array_key_exists('notifications', $decoded)) {
            return new self(
                ResumableCursor::from(data_get($decoded, 'notifications')),
                ResumableCursor::from(data_get($decoded, 'records')),
            );
        }

        return new self(ResumableCursor::from($cursor), ResumableCursor::from($cursor));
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
