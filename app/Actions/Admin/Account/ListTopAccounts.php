<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Dto\Admin\Account\AccountActivity;
use App\Models\Account;
use App\Support\Admin\Account\AccountSummary;
use Illuminate\Support\Collection;

class ListTopAccounts
{
    public const int TOP_PER_MEASURE = 25;

    /**
     * The leaders of each measure (posts sent, via API and MCP, channels, failed), most posts first.
     *
     * @return list<array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string, posts: int, automated: int, channels: int, failed: int}>
     */
    public static function execute(AccountActivity $activity): array
    {
        $channels = $activity->channels->map(fn (array $health): int => data_get($health, 'total'));
        $ids = collect([$activity->sent, $activity->failed, $activity->automated, $channels])
            ->flatMap(fn (Collection $counts): array => $counts->sortDesc()->take(self::TOP_PER_MEASURE)->keys()->all())
            ->unique()
            ->values();
        $accounts = Account::query()->whereIn('id', $ids)->with(['owner', 'plan'])->get()->keyBy('id');

        return $ids
            ->map(fn (string $accountId): array => [
                ...AccountSummary::of($accountId, $accounts->get($accountId)),
                'posts' => $activity->sentBy($accountId),
                'automated' => $activity->automatedBy($accountId),
                'channels' => (int) $channels->get($accountId, 0),
                'failed' => $activity->failedFor($accountId),
            ])
            ->sortByDesc('posts')
            ->values()
            ->all();
    }
}
