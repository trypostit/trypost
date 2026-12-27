<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

interface SendsWithSocialTimeout
{
    public function forSending(): static;
}
