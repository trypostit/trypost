<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Analytics\ResolveAnalyticsAccountKey;
use App\Http\Resources\Admin\InviteResource;
use App\Http\Resources\Admin\WorkspaceResource;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\Invite;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection as SupportCollection;

class BuildWorkspaces
{
    /** @return array{workspaces: list<array<string, mixed>>, channels_total: int, channels_by_network: array<string, int>, pending_invites: list<array<string, mixed>>} */
    public static function execute(User $user): array
    {
        $user->loadMissing('account');

        $workspaces = $user->workspaces()
            ->withPivot(['is_admin', 'requires_approval'])
            ->with(['account', 'members', 'socialAccounts'])
            ->orderBy('name')
            ->get();

        $channels = $workspaces->flatMap(fn (Workspace $workspace): Collection => $workspace->socialAccounts);
        $followers = self::latestFollowers($channels);
        $channels->each(fn (SocialAccount $channel): SocialAccount => $channel->setAttribute('latest_followers', data_get($followers, $channel->id)));

        $pendingInvites = Invite::query()
            ->whereHas('account', fn (Builder $account): Builder => $account->where('owner_id', $user->id))
            ->pending()
            ->latest()
            ->get(['id', 'email', 'is_admin']);

        return [
            'workspaces' => WorkspaceResource::collection($workspaces)->resolve(),
            'channels_total' => $channels->count(),
            'channels_by_network' => WorkspaceResource::channelsByNetwork($channels),
            'pending_invites' => InviteResource::collection($pendingInvites)->resolve(),
        ];
    }

    /**
     * @param  SupportCollection<int, SocialAccount>  $channels
     * @return array<string, int>
     */
    private static function latestFollowers(SupportCollection $channels): array
    {
        $accountKeys = app(ResolveAnalyticsAccountKey::class)->forMany($channels);

        $latestDates = AnalyticsAccountDailySnapshot::query()
            ->whereIn('social_account_key', array_values($accountKeys))
            ->whereNotNull('followers_count')
            ->select('social_account_key')
            ->selectRaw('MAX(date) as latest_date')
            ->groupBy('social_account_key');

        $followersByKey = AnalyticsAccountDailySnapshot::query()
            ->joinSub($latestDates, 'latest', fn (JoinClause $join): JoinClause => $join
                ->on('analytics_account_daily_snapshots.social_account_key', '=', 'latest.social_account_key')
                ->on('analytics_account_daily_snapshots.date', '=', 'latest.latest_date'))
            ->get(['analytics_account_daily_snapshots.social_account_key', 'analytics_account_daily_snapshots.followers_count'])
            ->pluck('followers_count', 'social_account_key');

        return collect($accountKeys)
            ->map(fn (string $accountKey): ?int => $followersByKey->get($accountKey))
            ->filter(fn (?int $count): bool => filled($count))
            ->all();
    }
}
