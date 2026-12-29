<?php

declare(strict_types=1);

namespace App\Dto\Inbox\Concerns;

use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;

/**
 * A read of a newest-first list that stops at the time it read back to last
 * (the watermark). Caught up, it keeps only the watermark; stopped at its
 * budget, it also keeps the page to resume from and the newest time seen so
 * far, which becomes the watermark once every page is read.
 */
trait PagesBackToWatermark
{
    private function __construct(
        public readonly CarbonImmutable $watermark,
        public readonly ?string $after,
        public readonly CarbonImmutable $newest,
    ) {}

    public static function from(?string $stored, CarbonImmutable $since): static
    {
        $place = (array) json_decode((string) $stored, true);
        $watermark = NetworkTime::parse(data_get($place, 'watermark')) ?? $since;
        $after = data_get($place, 'after');

        if (blank($after)) {
            return static::caughtUp($watermark);
        }

        return static::resumeAt($watermark, (string) $after, NetworkTime::parse(data_get($place, 'newest')) ?? $watermark);
    }

    public static function caughtUp(CarbonImmutable $watermark): static
    {
        return new static($watermark, null, $watermark);
    }

    public static function resumeAt(CarbonImmutable $watermark, string $after, CarbonImmutable $newest): static
    {
        return new static($watermark, $after, $newest);
    }

    /**
     * Where the read ended: at the page it stopped on, or caught up to the
     * newest time it saw.
     */
    public function endedAt(?string $after, CarbonImmutable $newest): static
    {
        if (blank($after)) {
            return static::caughtUp($newest);
        }

        return static::resumeAt($this->watermark, $after, $newest);
    }

    public function isResuming(): bool
    {
        return filled($this->after);
    }

    public function toString(): string
    {
        if (! $this->isResuming()) {
            return (string) json_encode(['watermark' => $this->watermark->toIso8601String()]);
        }

        return (string) json_encode([
            'watermark' => $this->watermark->toIso8601String(),
            'after' => $this->after,
            'newest' => $this->newest->toIso8601String(),
        ]);
    }
}
