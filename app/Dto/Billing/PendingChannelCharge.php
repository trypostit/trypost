<?php

declare(strict_types=1);

namespace App\Dto\Billing;

final readonly class PendingChannelCharge
{
    public function __construct(
        public int $channels,
        public int $included,
    ) {}

    /**
     * @return array{channels: int, included: int}
     */
    public function toArray(): array
    {
        return [
            'channels' => $this->channels,
            'included' => $this->included,
        ];
    }
}
