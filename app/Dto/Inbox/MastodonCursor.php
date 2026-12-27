<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Support\Inbox\FailedReads;

/**
 * Where a Mastodon poll resumes. Comments and mentions keep the newest id of
 * each feed and the backlog of statuses the poll stopped before; direct
 * messages keep the time of the newest conversation read. Both keep the failed
 * reads of the ids still to read.
 */
final readonly class MastodonCursor
{
    /**
     * @param  list<string>  $backlog
     * @param  array<string, int>  $attempts
     */
    public function __construct(
        public ?string $notifications,
        public ?string $statuses,
        public array $backlog,
        public array $attempts,
        public ?string $watermark,
    ) {}

    public static function from(?string $cursor): self
    {
        $place = (array) json_decode((string) $cursor, true);

        return new self(
            notifications: data_get($place, 'notifications'),
            statuses: data_get($place, 'statuses'),
            backlog: collect((array) data_get($place, 'backlog', []))->map(fn (mixed $id): string => (string) $id)->values()->all(),
            attempts: (array) data_get($place, 'attempts', []),
            watermark: data_get($place, 'watermark'),
        );
    }

    /**
     * @param  list<string>  $backlog
     */
    public function nextFeed(MastodonFeeds $feeds, array $backlog, FailedReads $failures): string
    {
        return self::encode([
            'notifications' => $feeds->newestNotification ?? $this->notifications,
            'statuses' => $feeds->newestStatus ?? $this->statuses,
            'backlog' => $backlog,
        ], $failures->among($backlog));
    }

    public function nextDirectMessages(?string $watermark, FailedReads $failures): ?string
    {
        if (blank($watermark) && blank($failures->all())) {
            return null;
        }

        return self::encode(['watermark' => $watermark], $failures->all());
    }

    /**
     * @param  array<string, mixed>  $place
     * @param  array<string, int>  $attempts
     */
    private static function encode(array $place, array $attempts): string
    {
        if (filled($attempts)) {
            $place['attempts'] = $attempts;
        }

        return (string) json_encode($place);
    }
}
