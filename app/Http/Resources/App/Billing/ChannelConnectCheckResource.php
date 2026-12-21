<?php

declare(strict_types=1);

namespace App\Http\Resources\App\Billing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChannelConnectCheckResource extends JsonResource
{
    /**
     * @return array{allowed: bool, can_move: bool, owner_name: string, channels: int, included: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'allowed' => (bool) data_get($this->resource, 'allowed'),
            'can_move' => (bool) data_get($this->resource, 'can_move'),
            'owner_name' => (string) data_get($this->resource, 'owner_name'),
            'channels' => (int) data_get($this->resource, 'channels'),
            'included' => (int) data_get($this->resource, 'included'),
        ];
    }
}
