<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;

/**
 * A conversation poll's place: the time it reads back to and, when it
 * stopped at its budget, the page to resume from, the newest time seen so
 * far, the items of that page already read and, for each conversation of
 * that page already read whole, the time it had then.
 */
final readonly class ResumableCursor
{
    public function __construct(
        public ?CarbonImmutable $watermark,
        public ?string $after = null,
        public ?CarbonImmutable $newest = null,
        /** @var list<string> */
        public array $done = [],
        /** @var array<string, string> */
        public array $seen = [],
    ) {}

    public static function from(?string $cursor): self
    {
        $place = (array) json_decode((string) $cursor, true);

        return new self(
            NetworkTime::parse(data_get($place, 'watermark')),
            transform(data_get($place, 'after'), fn (mixed $after): string => (string) $after),
            NetworkTime::parse(data_get($place, 'newest')),
            collect((array) data_get($place, 'done', []))->map(fn (mixed $id): string => (string) $id)->values()->all(),
            collect((array) data_get($place, 'seen', []))->map(fn (mixed $at): string => (string) $at)->all(),
        );
    }

    public function stopAt(CarbonImmutable $since): CarbonImmutable
    {
        return $this->watermark ?? $since;
    }

    /**
     * Where the next poll starts: the page it stopped at (skipping the items
     * of it already read), or the newest time once every page was read.
     *
     * @param  list<string>  $done
     * @param  array<string, string>  $seen
     */
    public function next(?string $after, ?CarbonImmutable $newest, array $done = [], array $seen = []): ?string
    {
        if (blank($after) && blank($done) && blank($seen)) {
            return transform($newest ?? $this->watermark, fn (CarbonImmutable $watermark): string => (string) json_encode(['watermark' => $watermark->toIso8601String()]));
        }

        $place = [
            'watermark' => $this->watermark?->toIso8601String(),
            'after' => $after,
            'newest' => $newest?->toIso8601String(),
        ];

        if (filled($done)) {
            $place['done'] = $done;
        }

        if (filled($seen)) {
            $place['seen'] = $seen;
        }

        return (string) json_encode($place);
    }
}
