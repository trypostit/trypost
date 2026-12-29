<?php

declare(strict_types=1);

namespace App\Services\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;

/**
 * How long one inbox poll may keep reading (trypost.inbox.poll_budget_seconds).
 * Scoped, so each queued sync starts its own budget when it first asks.
 * A driver checks it between units of work (a post, a page) and, once it is
 * spent, returns what it read with a cursor that resumes there.
 */
#[Scoped]
final readonly class InboxSyncBudget
{
    private CarbonImmutable $deadline;

    public function __construct(?CarbonImmutable $deadline = null)
    {
        $this->deadline = $deadline ?? now()->toImmutable()->addSeconds((int) config('trypost.inbox.poll_budget_seconds'));
    }

    public function isExhausted(): bool
    {
        return ! now()->lessThan($this->deadline);
    }
}
