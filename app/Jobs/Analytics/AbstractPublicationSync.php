<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\AdvanceAnalyticsSyncState;
use App\Actions\Analytics\QueueFirstPublicationReads;
use App\Actions\Post\ImportExternalPosts;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\CollectionError;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\AbstractPublicationHistoryCollector;
use App\Services\Analytics\Collectors\Publications\PublicationHistoryCollectorFactory;
use App\Support\Analytics\AnalyticsJobLog;
use App\Support\Analytics\AnalyticsRateLimits;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

abstract class AbstractPublicationSync implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 6;

    public int $timeout = 180;

    private const int MAX_TRANSIENT_RETRIES = 5;

    private const array ERRORS_BEFORE_THE_REQUEST = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR];

    public int $transientRetries = 0;

    public function __construct(
        public string $socialAccountId,
        public string $syncStateId,
        int $transientRetries = 0,
    ) {
        $this->transientRetries = $transientRetries;
        $this->onQueue('analytics');
    }

    abstract protected function collector(): SyncCollector;

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            new RateLimited('analytics-publications'),
            (new WithoutOverlapping("analytics-{$this->collector()->value}:{$this->socialAccountId}"))
                ->releaseAfter(300)
                ->expireAfter($this->timeout + 30),
        ];
    }

    /** @return list<Limit> */
    public function analyticsRateLimits(): array
    {
        return AnalyticsRateLimits::for(SocialAccount::query()->find($this->socialAccountId));
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [300, 3600, 7200, 10800, 14400];
    }

    public function handle(
        AdvanceAnalyticsSyncState $sync,
        PublicationHistoryCollectorFactory $collectors,
        QueueFirstPublicationReads $firstReads,
        AnalyticsJobLog $log,
    ): void {
        $channel = SocialAccount::query()
            ->collectingAnalytics()
            ->includedInAnalytics()
            ->find($this->socialAccountId);

        if (! $channel?->workspace->account->hasAppAccess() || ! $this->mayStart($channel)) {
            return;
        }

        if (! ChannelPermissions::permits($channel, GatedFeature::PostHistory)) {
            $sync->pause($this->syncStateId, $channel->id);

            return;
        }

        $capture = $sync->begin(
            $this->syncStateId,
            restartTerminal: $this->restartTerminal(),
            socialAccountId: $channel->id,
        );

        if (! $capture) {
            return;
        }

        $collector = $this->collector()->value;
        $cursorLabel = self::cursorLabel($capture['cursor']);
        $log->record($channel, $collector, $cursorLabel, $this->attempts(), 'started');

        try {
            $page = $this->readPage($collectors->for($channel), $channel, $capture);
        } catch (AnalyticsCollectionException $exception) {
            if ($exception->skipped) {
                $sync->releaseReservedReads($this->syncStateId, $capture['revision'], $channel->id);

                return;
            }

            if ($exception->category === CollectionError::InvalidCursor) {
                $log->record($channel, $collector, $cursorLabel, $this->attempts(), $exception->category->value);
                $this->handleInvalidCursor($sync, $channel, $capture['revision']);

                return;
            }

            $this->recordFailure($sync, $log, $channel, $capture['revision'], $cursorLabel, $exception->category, $exception->retryAt, releaseReservedReads: true);

            return;
        } catch (ConnectionException $exception) {
            $this->recordFailure($sync, $log, $channel, $capture['revision'], $cursorLabel, CollectionError::Transient, null, releaseReservedReads: self::neverReachedProvider($exception));

            return;
        }

        $result = $sync->handle($this->syncStateId, $capture['revision'], $channel, $page);
        $log->record($channel, $collector, $cursorLabel, $this->attempts(), $result['terminal'] ? 'completed' : 'page_advanced');
        foreach (rescue(fn (): array => ImportExternalPosts::execute($channel), []) as $postId) {
            ImportExternalPostMedia::dispatch($postId);
        }
        $firstReads->forPage($channel, $page);

        if ($result['advanced'] && ! $result['terminal']) {
            static::dispatch($channel->id, $this->syncStateId)->afterCommit();
        }
    }

    /** @param array{cursor: ?string, revision: int, cutoff: CarbonImmutable, page_size: ?int, published_before: ?CarbonImmutable} $capture */
    private function readPage(AbstractPublicationHistoryCollector $collector, SocialAccount $channel, array $capture): PublicationPage
    {
        if (blank($capture['page_size'])) {
            return $collector->page($channel, $capture['cursor'], $capture['cutoff']);
        }

        if ($capture['page_size'] === 0) {
            return PublicationPage::notRequested();
        }

        return $collector->pageOfSize($channel, $capture['cursor'], $capture['cutoff'], $capture['page_size'], $capture['published_before']);
    }

    private static function cursorLabel(?string $cursor): string
    {
        if (blank($cursor)) {
            return 'cursor:start';
        }

        $hash = hash('sha256', $cursor);

        return "cursor:{$hash}";
    }

    private static function neverReachedProvider(ConnectionException $exception): bool
    {
        $connectionFailure = $exception->getPrevious();
        if (! $connectionFailure instanceof ConnectException) {
            return false;
        }

        return collect(self::ERRORS_BEFORE_THE_REQUEST)
            ->containsStrict(data_get($connectionFailure->getHandlerContext(), 'errno'));
    }

    public function failed(?Throwable $exception): void
    {
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account) {
            app(AnalyticsJobLog::class)->record($account, $this->collector()->value, 'cursor:queue_failed', $this->attempts(), 'queue_failed');
        }

        AnalyticsSyncState::query()
            ->whereKey($this->syncStateId)
            ->where('social_account_id', $this->socialAccountId)
            ->pendingOrRunning()
            ->update([
                'status' => SyncStatus::Failed,
                'last_error_category' => 'queue_failed',
            ]);
    }

    private function recordFailure(
        AdvanceAnalyticsSyncState $sync,
        AnalyticsJobLog $log,
        SocialAccount $account,
        int $revision,
        string $cursorLabel,
        CollectionError $category,
        ?CarbonImmutable $providerRetryAt,
        bool $releaseReservedReads = false,
    ): void {
        $collector = $this->collector()->value;
        $transient = $category->isTransient();

        $terminal = ! $transient || $this->transientRetries >= self::MAX_TRANSIENT_RETRIES;
        $failureCategory = $category->value;
        if ($terminal && $transient) {
            $failureCategory = 'queue_failed';
        }

        $sync->recordFailure($this->syncStateId, $revision, $failureCategory, $terminal, $account->id, $releaseReservedReads);

        if ($terminal) {
            $log->record($account, $collector, $cursorLabel, $this->attempts(), $category->value);

            return;
        }

        $delay = $this->transientDelaySeconds($providerRetryAt);
        $log->record($account, $collector, $cursorLabel, $this->attempts(), $category->value, CarbonImmutable::now('UTC')->addSeconds($delay)->toIso8601String());
        static::dispatch($account->id, $this->syncStateId, $this->transientRetries + 1)->delay($delay);
    }

    private function transientDelaySeconds(?CarbonImmutable $providerRetryAt): int
    {
        $backoff = $this->backoff();
        $delay = $backoff[min($this->transientRetries, count($backoff) - 1)];
        $now = CarbonImmutable::now('UTC');
        $providerDelay = $providerRetryAt ? (int) ceil($now->diffInSeconds($providerRetryAt->min($now->endOfDay()), false)) : 0;

        return max($delay, $providerDelay);
    }

    protected function mayStart(SocialAccount $account): bool
    {
        return true;
    }

    protected function restartTerminal(): bool
    {
        return false;
    }

    protected function resetInvalidCursor(AdvanceAnalyticsSyncState $sync, SocialAccount $account, int $revision): void
    {
        if ($sync->resetInvalidCursor($this->syncStateId, $revision, $account->id)) {
            static::dispatch($account->id, $this->syncStateId)->afterCommit();
        }
    }

    abstract protected function handleInvalidCursor(AdvanceAnalyticsSyncState $sync, SocialAccount $account, int $revision): void;
}
