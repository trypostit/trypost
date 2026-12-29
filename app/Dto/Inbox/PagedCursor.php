<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

interface PagedCursor
{
    public function isResuming(): bool;

    public function toString(): string;
}
