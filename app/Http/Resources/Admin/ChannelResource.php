<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialAccount
 *
 * @property-read int|null $latest_followers
 */
class ChannelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'name' => $this->display_name,
            'profile_url' => $this->profile_url,
            'followers' => $this->latest_followers,
            'status' => $this->status->value,
            'last_verified_at' => $this->last_verified_at?->toIso8601String(),
            'missing_permissions' => collect(ChannelPermissions::missing($this->resource))->keys()->all(),
        ];
    }
}
