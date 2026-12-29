<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Carbon\CarbonImmutable;

/**
 * The comment scan of a channel's recent publications (Facebook, Instagram,
 * Threads). A complete scan keeps when it ran and the next one starts from
 * the newest publication again; one stopped at its budget keeps the last
 * publication it read and resumes after it.
 */
final readonly class RecentPublicationsCursor
{
    private function __construct(
        public ?CarbonImmutable $scannedAt,
        public ?string $resumeAfter,
    ) {}

    public static function from(?string $stored): self
    {
        $place = (array) json_decode((string) $stored, true);
        $resumeAfter = data_get($place, 'resume_after');

        if (filled($resumeAfter)) {
            return self::resumeAfter((string) $resumeAfter);
        }

        return self::caughtUp(CarbonImmutable::parse((string) data_get($place, 'scanned_at', CarbonImmutable::now()->toIso8601String())));
    }

    public static function caughtUp(CarbonImmutable $scannedAt): self
    {
        return new self($scannedAt, null);
    }

    public static function resumeAfter(string $providerPostId): self
    {
        return new self(null, $providerPostId);
    }

    public function toString(): string
    {
        if (filled($this->resumeAfter)) {
            return (string) json_encode(['resume_after' => $this->resumeAfter]);
        }

        return (string) json_encode(['scanned_at' => $this->scannedAt?->toIso8601String()]);
    }
}
