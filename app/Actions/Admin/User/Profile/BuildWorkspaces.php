<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Http\Resources\Admin\InviteResource;
use App\Http\Resources\Admin\WorkspaceResource;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\Invite;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuildWorkspaces
{
    /** @return array{workspaces: list<array<string, mixed>>, channels_total: int, channels_by_network: array<string, int>, pending_invites: list<array<string, mixed>>} */
    public static function execute(User $user): array
    {
        $user->loadMissing('account');

        $workspaces = $user->workspaces()
            ->withPivot(['is_admin', 'requires_approval'])
            ->with([
                'account',
                'members',
                'socialAccounts' => fn (HasMany $channels): HasMany => $channels->addSelect(['latest_followers' => AnalyticsAccountDailySnapshot::query()
                    ->select('followers_count')
                    ->whereColumn('social_account_id', 'social_accounts.id')
                    ->whereNotNull('followers_count')
                    ->latest('date')
                    ->limit(1),
                ])->withCasts(['latest_followers' => 'integer']),
            ])
            ->orderBy('name')
            ->get();

        $channels = $workspaces->flatMap(fn (Workspace $workspace): Collection => $workspace->socialAccounts);

        $pendingInvites = Invite::query()
            ->whereHas('account', fn (Builder $account): Builder => $account->where('owner_id', $user->id))
            ->pending()
            ->latest()
            ->get(['id', 'email', 'is_admin']);

        return [
            'workspaces' => WorkspaceResource::collection($workspaces)->resolve(),
            'channels_total' => $channels->count(),
            'channels_by_network' => $channels
                ->countBy(fn (SocialAccount $channel): string => $channel->platform->network())
                ->sortDesc()
                ->all(),
            'pending_invites' => InviteResource::collection($pendingInvites)->resolve(),
        ];
    }
}
