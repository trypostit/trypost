<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\Billing\Currency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{currency: Currency, rate: float|null} $resource
 */
class WalletTopUpQuoteResource extends JsonResource
{
    /**
     * @return array{currency: string, rate: float|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => data_get($this->resource, 'currency')->value,
            'rate' => data_get($this->resource, 'rate'),
        ];
    }
}
