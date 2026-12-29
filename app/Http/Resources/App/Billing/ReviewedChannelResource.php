<?php

declare(strict_types=1);

namespace App\Http\Resources\App\Billing;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialAccount
 */
class ReviewedChannelResource extends JsonResource
{
    /**
     * @return array{id: string, platform: string, display_label: ?string, handle_label: ?string, avatar_url: ?string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'display_label' => $this->display_label,
            'handle_label' => $this->handle_label,
            'avatar_url' => $this->avatar_url,
        ];
    }
}
