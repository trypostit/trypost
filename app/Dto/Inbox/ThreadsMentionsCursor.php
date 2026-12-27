<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;

/**
 * The Threads mentions read, in Unix seconds. Caught up, it keeps the newest
 * mention's time and the next read covers that time to now. Stopped before
 * the last page, it keeps that window and the page it reached, so the next
 * read finishes the older mentions before it moves the watermark.
 */
final readonly class ThreadsMentionsCursor implements PagedCursor
{
    private function __construct(
        public int $since,
        public int $until,
        public ?string $after,
        public int $newest,
    ) {}

    public static function from(?string $stored, CarbonImmutable $since): self
    {
        $place = (array) json_decode((string) $stored, true);
        $after = data_get($place, 'after');

        if (blank($after)) {
            return self::caughtUp((int) data_get($place, 'watermark', $since->getTimestamp()));
        }

        return self::resumeAt((int) data_get($place, 'since'), (int) data_get($place, 'until'), (string) $after, (int) data_get($place, 'newest'));
    }

    public static function caughtUp(int $watermark): self
    {
        return new self($watermark, CarbonImmutable::now()->getTimestamp(), null, $watermark);
    }

    public static function resumeAt(int $since, int $until, string $after, int $newest): self
    {
        return new self($since, $until, $after, $newest);
    }

    public function endedAt(?string $after, int $newest): self
    {
        if (blank($after)) {
            return self::caughtUp($newest);
        }

        return self::resumeAt($this->since, $this->until, $after, $newest);
    }

    public function isResuming(): bool
    {
        return filled($this->after);
    }

    public function toString(): string
    {
        if (! $this->isResuming()) {
            return (string) json_encode(['watermark' => $this->newest]);
        }

        return (string) json_encode(['since' => $this->since, 'until' => $this->until, 'after' => $this->after, 'newest' => $this->newest]);
    }
}
