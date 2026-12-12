<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Support\ChannelPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SocialAccountResource extends JsonResource
{
    public const string ANALYTICS_ENABLED_DESCRIPTION = 'analytics_enabled (list-social-accounts-tool) is false on an X channel whose X analytics the account owner has not turned on (TryPost Cloud, where X reads are paid from the balance): its numbers then stop at the last update, and only the owner can turn it on, in the TryPost app; turning it on fetches no earlier history. An X channel with it on also stops reading while the balance cannot pay. It is true on every other channel.';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform?->value,
            'display_name' => $this->display_name,
            'username' => $this->username,
            'status' => $this->status?->value,
            'has_posting_schedule' => $this->hasPostingSchedule(),
            'timezone' => $this->timezone,
            'posting_goal' => $this->posting_goal,
            'max_content_length' => $this->maxContentLength(),
            'long_posts' => $this->hasXLongPosts(),
            'verified_badge' => $this->verified_badge,
            'analytics_enabled' => $this->isAnalyticsEnabled(),
            'missing_permissions' => collect(ChannelPermissions::missing($this->resource))->keys()->all(),
        ];
    }
}
