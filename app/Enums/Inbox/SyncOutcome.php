<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum SyncOutcome: string
{
    case CaughtUp = 'caught_up';
    case StoppedAtBudget = 'stopped_at_budget';
    case WaitingForLimit = 'waiting_for_limit';
    case Unfunded = 'unfunded';
    case Failed = 'failed';
    case FailedUnfunded = 'failed_unfunded';

    public function readEverything(): bool
    {
        return match ($this) {
            self::CaughtUp, self::WaitingForLimit, self::Unfunded => true,
            self::StoppedAtBudget, self::Failed, self::FailedUnfunded => false,
        };
    }
}
