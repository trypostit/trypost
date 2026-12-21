<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Dto\Billing\ChannelCharge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ChannelCharge
 */
class ChannelChargeResource extends JsonResource
{
    /**
     * @return array{due_now: string, monthly: string, tiers: list<array{from: int, up_to: ?int, price: string, flat: bool, channels: int, amount: ?string, unit_price: ?string}>}
     */
    public function toArray(Request $request): array
    {
        return $this->resource->toArray();
    }
}
