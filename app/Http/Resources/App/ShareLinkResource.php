<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\ShareLink\Status;
use App\Http\Resources\Share\ConnectedChannelResource;
use App\Models\ShareLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ShareLink
 */
class ShareLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status();

        return [
            'id' => $this->id,
            'label' => $this->label,
            'status' => $status->value,
            'url' => $this->when($status === Status::Active, fn (): string => $this->url()),
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'creator' => $this->creator?->name,
            'channels' => ConnectedChannelResource::collection($this->whenLoaded('socialAccounts')),
        ];
    }
}
