<?php

declare(strict_types=1);

namespace App\Dto\Billing;

final readonly class ChannelCharge
{
    public function __construct(
        public string $dueNow,
        public string $monthly,
    ) {}

    /**
     * @return array{due_now: string, monthly: string}
     */
    public function toArray(): array
    {
        return [
            'due_now' => $this->dueNow,
            'monthly' => $this->monthly,
        ];
    }
}
