<?php

declare(strict_types=1);

namespace App\Console\Commands\Analytics;

use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;
use App\Support\Analytics\SyncCadence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('analytics:dispatch-publication-metrics')]
#[Description('Dispatch daily publication metric collection for eligible accounts')]
class DispatchPublicationMetrics extends Command
{
    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC');

        SocialAccount::query()
            ->collectingAnalytics()
            ->includedInAnalytics()
            ->with('workspace.account.subscriptions')
            ->lazyById(100)
            ->each(function (SocialAccount $channel) use ($now): void {
                if (! $channel->workspace->account->hasAppAccess()) {
                    return;
                }

                $windowStart = SyncCadence::metricsWindowStart($channel->platform, $now);

                AnalyticsPublication::query()
                    ->available()
                    ->where('social_account_id', $channel->id)
                    ->where('provider_published_at', '<=', $now->subMinutes(SyncCadence::FIRST_READ_DELAY_MINUTES))
                    ->where(fn (Builder $query): Builder => $query
                        ->where(fn (Builder $measured): Builder => $measured
                            ->has('dailySnapshots')
                            ->where(fn (Builder $due): Builder => $this->whereDueForRead($due, $channel->platform, $now, $windowStart)))
                        ->orWhere(fn (Builder $unmeasured): Builder => $this->whereDueForFirstRead($unmeasured, $channel)))
                    ->where(function ($query) use ($now): void {
                        $query->where('content_type', '!=', PublicationContentType::Story)
                            ->orWhere('provider_published_at', '>=', $now->subDay());
                    })
                    ->lazyById(100)
                    ->each(fn (AnalyticsPublication $publication) => CollectPublicationMetrics::dispatch(
                        $publication->id,
                        $now->toDateString(),
                        $publication->provider_published_at->lessThan($windowStart),
                    ));
            });

        return self::SUCCESS;
    }

    private function whereDueForFirstRead(Builder $query, SocialAccount $channel): Builder
    {
        return $query
            ->whereDoesntHave('dailySnapshots')
            ->when(
                $channel->firstAnalyticsReadSince(),
                fn (Builder $since, CarbonInterface $enabledAt): Builder => $since->where('provider_published_at', '>=', $enabledAt),
            );
    }

    /**
     * Posts the daily run reads again: every day of the window, or only the scheduled ages on X.
     */
    private function whereDueForRead(Builder $query, Platform $platform, CarbonImmutable $now, CarbonImmutable $windowStart): Builder
    {
        return $query->when(
            SyncCadence::metricsDays($platform),
            fn (Builder $scheduled, array $ages): Builder => collect($ages)->reduce(
                fn (Builder $scheduled, int $age): Builder => $scheduled->orWhereBetween('provider_published_at', [
                    $now->subDays($age)->startOfDay(),
                    $now->subDays($age)->endOfDay(),
                ]),
                $scheduled,
            ),
            fn (Builder $daily): Builder => $daily->where('provider_published_at', '>=', $windowStart),
        );
    }
}
