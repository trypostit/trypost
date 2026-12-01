<?php

declare(strict_types=1);

namespace App\Actions\Admin\SocialAccount;

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Support\Admin\Percent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildChannelDistribution
{
    /**
     * @return array{
     *     totals: array{channels: int, accounts: int, first: int},
     *     channels: list<array{key: string, label: string, platform: string, count: int, share: float}>,
     *     accounts: list<array{key: string, label: string, platform: string, count: int, share: float, per_account: float}>,
     *     first: list<array{key: string, label: string, platform: string, count: int, share: float}>
     * }
     */
    public static function execute(): array
    {
        $groups = SocialAccount::query()
            ->join('workspaces', 'workspaces.id', '=', 'social_accounts.workspace_id')
            ->select('workspaces.account_id', 'social_accounts.platform', 'social_accounts.status')
            ->selectRaw('count(*) as total')
            ->selectRaw('min(social_accounts.created_at) as first_created_at')
            ->groupBy('workspaces.account_id', 'social_accounts.platform', 'social_accounts.status')
            ->toBase()
            ->get()
            ->map(fn (object $group): array => [
                'account_id' => (string) $group->account_id,
                'network' => Platform::from((string) $group->platform)->network(),
                'connected' => $group->status === Status::Connected->value,
                'total' => (int) $group->total,
                'first_created_at' => CarbonImmutable::parse($group->first_created_at, 'UTC'),
            ]);

        $connected = $groups->where('connected', true);
        $channelCounts = $connected->groupBy('network')->map(fn (Collection $rows): int => (int) $rows->sum('total'));
        $accountCounts = $connected->groupBy('network')->map(fn (Collection $rows): int => $rows->unique('account_id')->count());
        $accountsWithChannel = $connected->unique('account_id')->count();
        $firstCounts = $groups->sortBy('first_created_at')->unique('account_id')->countBy('network');

        return [
            'totals' => [
                'channels' => (int) $connected->sum('total'),
                'accounts' => $accountsWithChannel,
                'first' => $firstCounts->sum(),
            ],
            'channels' => self::rows($channelCounts, (int) $connected->sum('total')),
            'accounts' => collect(self::rows($accountCounts, $accountsWithChannel))
                ->map(fn (array $row): array => [
                    ...$row,
                    'per_account' => round((int) $channelCounts->get(data_get($row, 'key'), 0) / data_get($row, 'count'), 1),
                ])
                ->all(),
            'first' => self::rows($firstCounts, $firstCounts->sum()),
        ];
    }

    /**
     * @param  Collection<string, int>  $counts
     * @return list<array{key: string, label: string, platform: string, count: int, share: float}>
     */
    private static function rows(Collection $counts, int $whole): array
    {
        return $counts
            ->sortDesc()
            ->map(fn (int $count, string $network): array => [
                'key' => $network,
                'label' => Platform::from($network)->label(),
                'platform' => $network,
                'count' => $count,
                'share' => Percent::of($count, $whole),
            ])
            ->values()
            ->all();
    }
}
