<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Offer
 */
class OfferRedemptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'redeemed_at' => data_get($this->resource, 'pivot.redeemed_at'),
        ];
    }
}
