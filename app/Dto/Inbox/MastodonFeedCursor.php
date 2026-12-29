<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Support\Inbox\FailedReads;

/**
 * Where a Mastodon comment or mention poll resumes: the newest id read from
 * each feed (null until that feed was first read), the backlog of statuses
 * the poll stopped before and the failed reads of those still to read.
 */
final readonly class MastodonFeedCursor
{
    /**
     * @param  list<string>  $backlog
     * @param  array<string, int>  $attempts
     */
    private function __construct(
        public ?string $notifications,
        public ?string $statuses,
        public array $backlog,
        public array $attempts,
    ) {}

    public static function from(?string $stored): self
    {
        $place = (array) json_decode((string) $stored, true);

        return new self(
            notifications: data_get($place, 'notifications'),
            statuses: data_get($place, 'statuses'),
            backlog: collect((array) data_get($place, 'backlog', []))->map(fn (mixed $id): string => (string) $id)->values()->all(),
            attempts: (array) data_get($place, 'attempts', []),
        );
    }

    /**
     * @param  list<string>  $backlog
     */
    public function afterRead(MastodonFeeds $feeds, array $backlog, FailedReads $failures): self
    {
        return new self(
            $feeds->newestNotification ?? $this->notifications,
            $feeds->newestStatus ?? $this->statuses,
            $backlog,
            $failures->among($backlog),
        );
    }

    public function toString(): string
    {
        $place = ['notifications' => $this->notifications, 'statuses' => $this->statuses, 'backlog' => $this->backlog];

        if (filled($this->attempts)) {
            $place['attempts'] = $this->attempts;
        }

        return (string) json_encode($place);
    }
}
