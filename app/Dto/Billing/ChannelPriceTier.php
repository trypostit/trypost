<?php

declare(strict_types=1);

namespace App\Dto\Billing;

final readonly class ChannelPriceTier
{
    public function __construct(
        public int $from,
        public ?int $upTo,
        public string $price,
        public bool $flat,
        public int $channels = 0,
        public ?string $amount = null,
        public ?string $unitPrice = null,
    ) {}

    /**
     * @return array{from: int, up_to: ?int, price: string, flat: bool, channels: int, amount: ?string, unit_price: ?string}
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'up_to' => $this->upTo,
            'price' => $this->price,
            'flat' => $this->flat,
            'channels' => $this->channels,
            'amount' => $this->amount,
            'unit_price' => $this->unitPrice,
        ];
    }
}
