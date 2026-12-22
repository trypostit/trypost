<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class ResolveExportableChannelKeys
{
    /**
     * @param  list<array{id: string, platform: string, analytics_key: string}>  $channels
     * @param  EloquentCollection<int, SocialAccount>  $selected
     * @param  array<string, string>|null  $keys
     * @return array<string, string>|null
     */
    public function execute(Workspace $workspace, array $channels, EloquentCollection $selected, ?array $keys): ?array
    {
        $inView = collect($channels);

        if ($selected->isNotEmpty()) {
            $inView = $inView->whereIn('id', $selected->modelKeys());
        }

        $exportable = $inView->filter(fn (array $channel): bool => Platform::from(data_get($channel, 'platform'))->allowsInsightsExport());

        if ($exportable->count() === $inView->count()) {
            return $keys;
        }

        $exportableKeys = $exportable->pluck('analytics_key', 'id')->all();

        if ($selected->isNotEmpty()) {
            return $exportableKeys;
        }

        return [...$exportableKeys, ...$this->historyKeys($workspace, collect($channels)->pluck('analytics_key'))];
    }

    /**
     * @param  Collection<int, string>  $connectedKeys
     * @return array<string, string>
     */
    private function historyKeys(Workspace $workspace, Collection $connectedKeys): array
    {
        $exportablePlatforms = collect(Platform::cases())->filter(fn (Platform $platform): bool => $platform->allowsInsightsExport());

        return collect([AnalyticsPublication::class, AnalyticsAccountDailySnapshot::class])
            ->flatMap(fn (string $model) => $model::query()
                ->whereBelongsTo($workspace)
                ->whereIn('platform', $exportablePlatforms)
                ->whereNotIn('social_account_key', $connectedKeys)
                ->distinct()
                ->pluck('social_account_key'))
            ->unique()
            ->mapWithKeys(fn (string $key): array => [$key => $key])
            ->all();
    }
}
