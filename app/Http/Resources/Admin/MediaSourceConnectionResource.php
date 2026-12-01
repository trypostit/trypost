<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\MediaSourceConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MediaSourceConnection
 */
class MediaSourceConnectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source->value,
            'label' => $this->source->label(),
            'connected_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
