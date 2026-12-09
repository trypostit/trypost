<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\SocialAccount\Platform;
use App\Support\ChannelPermissions;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SocialAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform,
            'network' => $this->platform->network(),
            'platform_user_id' => $this->platform_user_id,
            'username' => $this->username,
            'display_name' => $this->display_name,
            'display_label' => $this->display_label,
            'handle_label' => $this->handle_label,
            'avatar_url' => $this->avatar_url,
            'verified_badge' => $this->verified_badge,
            'profile_url' => $this->profile_url,
            'status' => $this->status,
            'timezone' => $this->timezone,
            'has_posting_schedule' => $this->hasPostingSchedule(),
            'error_message' => $this->error_message,
            'missing_permissions' => (object) ChannelPermissions::missing($this->resource),
            'x_analytics_enabled' => $this->xAnalyticsEnabled(),
            'can_toggle_x_analytics' => $this->canToggleXAnalytics($request),
            'last_used_at' => $this->last_used_at,
            'created_at' => $this->created_at,
        ];
    }

    private function canToggleXAnalytics(Request $request): bool
    {
        if ($this->platform !== Platform::X || ! WalletBilling::applies()) {
            return false;
        }

        return $request->user()?->can('manageBilling', $this->resource->loadMissing('workspace.account')->workspace->account) ?? false;
    }
}
