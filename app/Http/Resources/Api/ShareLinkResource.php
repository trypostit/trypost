<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Enums\ShareLink\Status;
use App\Models\ShareLink;
use App\Models\SocialAccount;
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
            'type' => $this->type->value,
            'label' => $this->label,
            'status' => $status->value,
            'url' => $this->when($status === Status::Active, fn (): string => $this->url()),
            'platforms' => data_get($this->settings, 'platforms', []),
            'expires_at' => $this->expires_at->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'social_accounts' => $this->socialAccounts->map(fn (SocialAccount $account): array => [
                'id' => $account->id,
                'platform' => $account->platform->value,
                'display_name' => $account->display_name,
                'username' => $account->username,
            ])->values()->all(),
        ];
    }
}
