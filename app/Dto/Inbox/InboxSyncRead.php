<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Enums\Inbox\SyncOutcome;
use Carbon\CarbonInterface;
use Throwable;

/**
 * What one poll read and how it ended: caught up, stopped at its budget with
 * a cursor that resumes there, waiting for the network's limit to lift,
 * short of funds for a read (X), or failed after keeping what it read.
 */
final readonly class InboxSyncRead
{
    /** @param  list<IncomingMessage>  $messages */
    private function __construct(
        public array $messages,
        public ?string $cursor,
        public SyncOutcome $outcome,
        public ?CarbonInterface $retryAt,
        public ?Throwable $failure,
    ) {}

    /** @param  list<IncomingMessage>  $messages */
    public static function caughtUp(array $messages, ?string $cursor): self
    {
        return new self($messages, $cursor, SyncOutcome::CaughtUp, null, null);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function stoppedAtBudget(array $messages, ?string $cursor): self
    {
        return new self($messages, $cursor, SyncOutcome::StoppedAtBudget, null, null);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function endedAt(array $messages, PagedCursor $cursor): self
    {
        if ($cursor->isResuming()) {
            return self::stoppedAtBudget($messages, $cursor->toString());
        }

        return self::caughtUp($messages, $cursor->toString());
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function waitUntil(array $messages, ?string $cursor, CarbonInterface $retryAt): self
    {
        return new self($messages, $cursor, SyncOutcome::WaitingForLimit, $retryAt, null);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function unfunded(array $messages, ?string $cursor): self
    {
        return new self($messages, $cursor, SyncOutcome::Unfunded, null, null);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function failedAfter(array $messages, ?string $cursor, Throwable $failure): self
    {
        return new self($messages, $cursor, SyncOutcome::Failed, null, $failure);
    }

    /** @param  list<IncomingMessage>  $messages */
    public static function failedUnfunded(array $messages, ?string $cursor, Throwable $failure): self
    {
        return new self($messages, $cursor, SyncOutcome::FailedUnfunded, null, $failure);
    }

    public function isPartial(): bool
    {
        return $this->outcome === SyncOutcome::StoppedAtBudget;
    }
}
