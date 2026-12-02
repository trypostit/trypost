<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Workspace
 */
class WorkspaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_owner' => $this->account?->owner_id === data_get($this->resource, 'pivot.user_id'),
            'is_admin' => (bool) data_get($this->resource, 'pivot.is_admin'),
            'requires_approval' => (bool) data_get($this->resource, 'pivot.requires_approval'),
            'created_at' => $this->created_at->toIso8601String(),
            'members' => $this->members->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'is_owner' => $this->account?->owner_id === $member->id,
            ])->values()->all(),
            'channels' => ChannelResource::collection($this->socialAccounts)->resolve(),
            'channels_by_network' => self::channelsByNetwork($this->socialAccounts),
        ];
    }

    /**
     * @param  Collection<int, SocialAccount>  $channels
     * @return array<string, int>
     */
    public static function channelsByNetwork(Collection $channels): array
    {
        return $channels
            ->countBy(fn (SocialAccount $channel): string => $channel->platform->network())
            ->sortDesc()
            ->all();
    }
}
