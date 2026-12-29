<?php

declare(strict_types=1);

namespace App\Support\Inbox;

final class MastodonContextBudget
{
    private int $spent = 0;

    public function __construct(private readonly int $calls) {}

    public function spend(): void
    {
        $this->spent++;
    }

    public function isSpent(): bool
    {
        return $this->spent >= $this->calls;
    }
}
