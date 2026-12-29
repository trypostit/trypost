<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\WritePublicationDailySnapshot;
use App\Actions\Post\AssignTikTokVideoId;
use App\Enums\Analytics\CollectionError;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Metrics\PublicationMetricsCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\TikTokPublicationMetricsCollector;
use App\Support\Analytics\AnalyticsJobLog;
use App\Support\Analytics\AnalyticsRateLimits;
use App\Support\Analytics\SyncCadence;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

class CollectPublicationMetrics implements ShouldQueue
{
    use Queueable;

    public const int MAX_METRIC_FAILURES = 3;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 180;

    public function __construct(
        public string $publicationId,
        public string $observationDate,
        public bool $baseline = false,
        public bool $refreshSameDay = false,
        public int $retryNumber = 0,
    ) {
        $this->onQueue('analytics');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            new RateLimited('analytics-publications'),
            (new WithoutOverlapping("analytics-metrics:{$this->publicationId}:{$this->observationDate}"))
                ->releaseAfter(300)
                ->expireAfter($this->timeout + 30),
        ];
    }

    /** @return list<Limit> */
    public function analyticsRateLimits(): array
    {
        $publication = AnalyticsPublication::query()->find($this->publicationId);

        return AnalyticsRateLimits::for($publication?->social_account_id
            ? SocialAccount::query()->find($publication->social_account_id)
            : null);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [300, 1800, 3600];
    }

    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->observationDate, 'UTC')->addDay()->endOfDay();
    }

    public function handle(
        PublicationMetricsCollectorFactory $collectors,
        AssignTikTokVideoId $assignVideoId,
        WritePublicationDailySnapshot $writer,
        AnalyticsJobLog $log,
    ): void {
        $date = CarbonImmutable::parse($this->observationDate, 'UTC');
        $today = CarbonImmutable::now('UTC')->startOfDay();

        if ($date->lessThan($today)) {
            if ($this->isAlreadyMeasured()) {
                return;
            }

            self::dispatch($this->publicationId, $today->toDateString(), $this->baseline);

            return;
        }

        $publication = AnalyticsPublication::query()->available()->find($this->publicationId);
        $channel = $publication ? SocialAccount::query()
            ->collectingAnalytics()
            ->includedInAnalytics()
            ->find($publication->social_account_id) : null;

        if (! $publication
            || ! $channel?->workspace->account->hasAppAccess()
            || ! $this->eligible($publication, $channel, $date)) {
            return;
        }

        $publication->setRelation('socialAccount', $channel);
        $readStartedAt = CarbonImmutable::now('UTC')->startOfSecond();

        try {
            $collector = $collectors->for($publication->platform);

            if ($collector instanceof TikTokPublicationMetricsCollector
                && ! ctype_digit($publication->remote_id)
                && filled($publication->post)) {
                $assignVideoId->handle($publication->post, $collector->publicVideoId($publication));
                $publication->refresh()->setRelation('socialAccount', $channel);
            }

            $observation = $collector->collect($publication, $date);
            $writer->handle($publication, $observation);
            $log->record($channel, 'publication_metrics', $this->observationDate, $this->attempts(), 'actual');

            if ($publication->metric_failures > 0) {
                $publication->forceFill(['metric_failures' => 0])->save();
            }
        } catch (AnalyticsCollectionException $exception) {
            if ($exception->skipped) {
                return;
            }

            $log->record($channel, 'publication_metrics', $this->observationDate, $this->attempts(), $exception->category->value);
            $this->recordTerminalFailure($publication, $exception, $readStartedAt);
            $this->retry($publication, $date, $exception->category, $exception->retryAt, $log);
        } catch (ConnectionException) {
            $log->record($channel, 'publication_metrics', $this->observationDate, $this->attempts(), CollectionError::Transient->value);
            $this->retry($publication, $date, CollectionError::Transient, null, $log);
        }
    }

    private function recordTerminalFailure(AnalyticsPublication $publication, AnalyticsCollectionException $exception, CarbonImmutable $readStartedAt): void
    {
        if ($exception->gone) {
            $this->recordGone($publication, $exception, $readStartedAt);

            return;
        }

        if (! $this->baseline || ! collect([CollectionError::Malformed, CollectionError::Unsupported])->containsStrict($exception->category)) {
            return;
        }

        $failures = $publication->metric_failures + 1;

        $publication->forceFill([
            'metric_failures' => $failures,
            'availability' => $failures >= self::MAX_METRIC_FAILURES
                ? PublicationAvailability::Unavailable
                : $publication->availability,
        ])->save();
    }

    /**
     * Under the row lock discovery writes with, so a sync that saw the post since
     * the second this read started wins over the deletion. A sync earlier in that
     * same second wins too: the deletion then waits for the next read.
     */
    private function recordGone(AnalyticsPublication $publication, AnalyticsCollectionException $exception, CarbonImmutable $readStartedAt): void
    {
        DB::transaction(function () use ($publication, $exception, $readStartedAt): void {
            $current = AnalyticsPublication::query()->lockForUpdate()->find($publication->id);

            if (blank($current) || $current->last_seen_at?->greaterThanOrEqualTo($readStartedAt)) {
                return;
            }

            $current->forceFill(['availability' => PublicationAvailability::Deleted])->save();

            if ($exception->deletedOnNetwork) {
                $current->post?->markPublicationDeleted();
            }
        });
    }

    private function eligible(AnalyticsPublication $publication, SocialAccount $account, CarbonImmutable $date): bool
    {
        if ($account->workspace_id !== $publication->workspace_id
            || $account->platform !== $publication->platform
            || $account->platform_user_id !== $publication->platform_user_id) {
            return false;
        }

        $isStory = $publication->content_type === PublicationContentType::Story
            && collect([Platform::Instagram, Platform::InstagramFacebook])->containsStrict($publication->platform);

        if ($isStory && CarbonImmutable::now('UTC')->greaterThanOrEqualTo($publication->provider_published_at->addDay())) {
            return false;
        }

        if (! $this->baseline && ! $isStory
            && $publication->provider_published_at->lessThan(SyncCadence::metricsWindowStart($publication->platform, $date))) {
            return false;
        }

        return ! $this->isAlreadyMeasured();
    }

    private function isAlreadyMeasured(): bool
    {
        if ($this->refreshSameDay) {
            return false;
        }

        return AnalyticsPublicationDailySnapshot::query()
            ->where('publication_id', $this->publicationId)
            ->where('date', $this->observationDate)
            ->exists();
    }

    private function retry(
        AnalyticsPublication $publication,
        CarbonImmutable $date,
        CollectionError $category,
        ?CarbonImmutable $providerRetryAt,
        AnalyticsJobLog $log,
    ): void {
        if (! collect([CollectionError::RateLimited, CollectionError::Transient, CollectionError::Delayed])->containsStrict($category) || $this->retryNumber >= 5) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $isStory = $publication->content_type === PublicationContentType::Story;
        $next = $isStory ? $now->addMinutes(30) : null;

        if (! $next) {
            foreach ([6, 10, 14, 18, 22] as $hour) {
                $window = $date->setTime($hour, 0);

                if ($window->greaterThan($now)) {
                    $next = $window;

                    break;
                }
            }
        }

        if (! $next) {
            return;
        }

        if ($providerRetryAt && $providerRetryAt->greaterThan($next)) {
            $next = $providerRetryAt;
        }

        if ($next->greaterThan($date->endOfDay())
            || ($isStory && $next->greaterThanOrEqualTo($publication->provider_published_at->addDay()))) {
            return;
        }

        $account = $publication->socialAccount;

        if ($account) {
            $log->record($account, 'publication_metrics', $this->observationDate, $this->attempts(), 'retry_scheduled', $next->toIso8601String());
        }

        self::dispatch(
            $publication->id,
            $this->observationDate,
            $this->baseline,
            $this->refreshSameDay,
            $this->retryNumber + 1,
        )->delay($next)->afterCommit();
    }
}
