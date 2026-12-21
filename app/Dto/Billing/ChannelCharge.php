<?php

declare(strict_types=1);

namespace App\Dto\Billing;

final readonly class ChannelCharge
{
    /**
     * @param  list<ChannelPriceTier>  $tiers
     */
    public function __construct(
        public string $dueNow,
        public string $monthly,
        public array $tiers = [],
    ) {}

    /**
     * @return array{due_now: string, monthly: string, tiers: list<array{from: int, up_to: ?int, price: string, flat: bool, channels: int, amount: ?string, unit_price: ?string}>}
     */
    public function toArray(): array
    {
        return [
            'due_now' => $this->dueNow,
            'monthly' => $this->monthly,
            'tiers' => collect($this->tiers)->map(fn (ChannelPriceTier $tier): array => $tier->toArray())->all(),
        ];
    }
}
