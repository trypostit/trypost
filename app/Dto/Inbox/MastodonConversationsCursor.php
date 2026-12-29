<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Support\Inbox\FailedReads;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;

/**
 * Where a Mastodon direct message poll resumes: the time of the newest
 * conversation read and the failed reads of the conversations still to read.
 */
final readonly class MastodonConversationsCursor
{
    /**
     * @param  array<string, int>  $attempts
     */
    private function __construct(
        public CarbonImmutable $watermark,
        public array $attempts,
    ) {}

    public static function from(?string $stored, CarbonImmutable $since): self
    {
        $place = (array) json_decode((string) $stored, true);

        return new self(NetworkTime::parse(data_get($place, 'watermark')) ?? $since, (array) data_get($place, 'attempts', []));
    }

    public static function at(CarbonImmutable $watermark, FailedReads $failures): self
    {
        return new self($watermark, $failures->all());
    }

    public function toString(): string
    {
        $place = ['watermark' => $this->watermark->toIso8601String()];

        if (filled($this->attempts)) {
            $place['attempts'] = $this->attempts;
        }

        return (string) json_encode($place);
    }
}
