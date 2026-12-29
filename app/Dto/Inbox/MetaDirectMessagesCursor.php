<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;

/**
 * A Meta direct message poll's place. Caught up, it keeps the time it read
 * back to. Stopped at its budget, it keeps the page it stopped on (none on
 * the first page), the newest time seen so far, the messages of that page
 * already read and, for each conversation of that page read whole, the time
 * it had then.
 */
final readonly class MetaDirectMessagesCursor implements PagedCursor
{
    /**
     * @param  list<string>  $done
     * @param  array<string, string>  $seen
     */
    private function __construct(
        public CarbonImmutable $watermark,
        public ?string $after,
        public CarbonImmutable $newest,
        public array $done,
        public array $seen,
    ) {}

    public static function from(?string $stored, CarbonImmutable $since): self
    {
        $place = (array) json_decode((string) $stored, true);
        $watermark = NetworkTime::parse(data_get($place, 'watermark')) ?? $since;
        $after = transform(data_get($place, 'after'), fn (mixed $after): string => (string) $after);
        $done = collect((array) data_get($place, 'done', []))->map(fn (mixed $id): string => (string) $id)->values()->all();
        $seen = collect((array) data_get($place, 'seen', []))->map(fn (mixed $at): string => (string) $at)->all();

        if (blank($after) && blank($done) && blank($seen)) {
            return self::caughtUp($watermark);
        }

        return self::resumeAt($watermark, $after, NetworkTime::parse(data_get($place, 'newest')) ?? $watermark, $done, $seen);
    }

    public static function caughtUp(CarbonImmutable $watermark): self
    {
        return new self($watermark, null, $watermark, [], []);
    }

    /**
     * @param  list<string>  $done
     * @param  array<string, string>  $seen
     */
    public static function resumeAt(CarbonImmutable $watermark, ?string $after, CarbonImmutable $newest, array $done, array $seen): self
    {
        return new self($watermark, $after, $newest, $done, $seen);
    }

    public function isResuming(): bool
    {
        return filled($this->after) || filled($this->done) || filled($this->seen);
    }

    public function toString(): string
    {
        if (! $this->isResuming()) {
            return (string) json_encode(['watermark' => $this->watermark->toIso8601String()]);
        }

        $place = [
            'watermark' => $this->watermark->toIso8601String(),
            'after' => $this->after,
            'newest' => $this->newest->toIso8601String(),
        ];

        if (filled($this->done)) {
            $place['done'] = $this->done;
        }

        if (filled($this->seen)) {
            $place['seen'] = $this->seen;
        }

        return (string) json_encode($place);
    }
}
