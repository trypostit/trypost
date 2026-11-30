<?php

declare(strict_types=1);

namespace App\Http\Resources\Share;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialAccount
 */
class ConnectedChannelResource extends JsonResource
{
    /**
     * @return array{id: string, platform: string, name: ?string, username: ?string, avatar: ?string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'name' => $this->display_name,
            'username' => $this->username,
            'avatar' => $this->avatar_url,
        ];
    }
}
