<?php

declare(strict_types=1);

namespace App\Dto\Billing;

final readonly class PendingChannelCharge
{
    public function __construct(
        public int $channels,
        public int $included,
        public bool $movesPlan,
    ) {}

    /**
     * @return array{channels: int, included: int, moves_plan: bool}
     */
    public function toArray(): array
    {
        return [
            'channels' => $this->channels,
            'included' => $this->included,
            'moves_plan' => $this->movesPlan,
        ];
    }
}
