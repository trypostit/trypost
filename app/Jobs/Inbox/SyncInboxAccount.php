<?php

declare(strict_types=1);

namespace App\Jobs\Inbox;

use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\InboxSyncRead;
use App\Enums\Analytics\CollectionError;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\SyncError;
use App\Enums\Inbox\SyncOutcome;
use App\Enums\SocialAccount\Platform;
use App\Events\InboxUpdated;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\ReceivesInboxWebhooks;
use App\Services\Inbox\InboxDrivers;
use App\Services\Inbox\InboxSyncBudget;
use App\Services\Social\Meta\GraphError;
use App\Support\Analytics\AnalyticsRateLimits;
use App\Support\Inbox\HostRequests;
use App\Support\Inbox\RedactedError;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SyncInboxAccount implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const int DEFAULT_POLL_MINUTES = 15;

    private const int MAX_BACKOFF_MINUTES = 60;

    private const array GRAPH_PLATFORMS = [Platform::Facebook, Platform::Instagram, Platform::InstagramFacebook, Platform::Threads];

    public int $uniqueFor = 900;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $socialAccountId, public ConversationKind $kind, public bool $backfill = false)
    {
        $this->onQueue('inbox');
    }

    public function uniqueId(): string
    {
        return "{$this->socialAccountId}:{$this->kind->value}";
    }

    public function handle(): void
    {
        $account = SocialAccount::query()->with('workspace.account.subscriptions')->find($this->socialAccountId);

        if (blank($account) || ! $account->syncsInbox()) {
            return;
        }

        $driver = app(InboxDrivers::class)->forPlatform($account->platform);

        if (! collect(app(InboxDrivers::class)->enabledKinds($account))->containsStrict($this->kind)) {
            return;
        }

        $state = InboxSyncState::query()->firstOrCreate(['social_account_id' => $account->id, 'kind' => $this->kind]);
        $since = now()->subDays((int) config('trypost.inbox.backfill_days'))->toImmutable();
        $resumesBackfill = blank($state->backfilled_at) && filled($state->cursor);

        if ($this->hostGuardSpent($account, $state)) {
            return;
        }

        app()->instance(InboxSyncBudget::class, InboxSyncBudget::start());
        $this->countHostRequests($account);

        try {
            $result = $driver->poll($account, $this->kind, $this->pollCursor($driver, $state, $resumesBackfill), $since);
        } catch (Throwable $exception) {
            $this->spendHostRequests($account);
            $this->recordPollFailure($account, $state, $exception, ! $account->isXInboxStillEnabled());

            return;
        }

        $this->spendHostRequests($account);

        try {
            $touched = UpsertInboxMessages::upsert($account, $result->messages);
        } catch (Throwable $exception) {
            $this->recordFailure($state, $exception, null);
            RedactedError::report($exception);

            return;
        }

        $completesBackfill = $this->backfill && $result->outcome->readEverything();
        $switchedDuringPoll = ! $account->isXInboxStillEnabled();

        $state->forceFill([
            'last_synced_at' => now(),
            'backfilled_at' => $completesBackfill ? now() : $state->backfilled_at,
        ]);

        if (! $switchedDuringPoll) {
            $state->cursor = $result->cursor;
        }

        $state->save();

        match ($result->outcome) {
            SyncOutcome::Failed => $this->recordPollFailure($account, $state, $result->failure, $switchedDuringPoll),
            SyncOutcome::FailedUnfunded => $this->recordUnfundedPollFailure($account, $state, $result->failure, $switchedDuringPoll),
            SyncOutcome::CaughtUp, SyncOutcome::StoppedAtBudget, SyncOutcome::WaitingForLimit, SyncOutcome::Unfunded => $this->recordRead($account, $state, $result, $switchedDuringPoll),
        };

        InboxUpdated::dispatchForConversations($touched);

        if ($completesBackfill && $driver instanceof ReceivesInboxWebhooks) {
            SubscribeInboxWebhooks::dispatch($account->id);
        }
    }

    /**
     * A backfill reads the backfill window again, unless it resumes one a
     * poll budget cut short or the network bills every read, whose polls
     * already read everything since the cursor.
     */
    private function pollCursor(InboxDriver $driver, InboxSyncState $state, bool $resumesBackfill): ?string
    {
        if (! $this->backfill || $resumesBackfill || $driver instanceof PaysPerRequest) {
            return $state->cursor;
        }

        return null;
    }

    /**
     * A failed poll, whether it read nothing or kept the pages it read before
     * failing, is recorded by what failed it. A poll the X Inbox switch was
     * turned during leaves the sync state as the switch left it.
     */
    private function recordRead(SocialAccount $account, InboxSyncState $state, InboxSyncRead $result, bool $switchedDuringPoll): void
    {
        $state->forceFill([
            'last_error' => null,
            'sync_error' => self::readSyncError($result),
            'consecutive_failures' => 0,
        ]);

        if (! $switchedDuringPoll) {
            $state->next_sync_at = $this->nextSyncAt($account, $state, $result);
        }

        $state->save();
    }

    private function recordPollFailure(SocialAccount $account, InboxSyncState $state, Throwable $exception, bool $switchedDuringPoll): void
    {
        if ($exception instanceof TokenExpiredException) {
            $account->markAsTokenExpired($exception->getMessage());

            return;
        }

        if ($switchedDuringPoll) {
            $this->reportUnexpected($exception);

            return;
        }

        if ($exception instanceof DirectMessagesUnavailableException) {
            $this->recordMessagesUnavailable($account, $state);

            return;
        }

        if ($exception instanceof PlatformUnavailableException) {
            $this->recordFailure($state, $exception, null);

            return;
        }

        $this->recordFailure($state, $exception, self::errorCategory($account, $exception));
        $this->reportUnexpected($exception);
    }

    /**
     * An X poll that failed while a read could not be paid for keeps waiting
     * for funds, so a credit brings it forward; the failure is still counted.
     */
    private function recordUnfundedPollFailure(SocialAccount $account, InboxSyncState $state, Throwable $exception, bool $switchedDuringPoll): void
    {
        if ($exception instanceof TokenExpiredException) {
            $account->markAsTokenExpired($exception->getMessage());

            return;
        }

        if (! $switchedDuringPoll) {
            $this->recordFailure($state, $exception, SyncError::Unfunded);
        }

        $this->reportUnexpected($exception);
    }

    private function reportUnexpected(Throwable $exception): void
    {
        if ($exception instanceof DirectMessagesUnavailableException || $exception instanceof PlatformUnavailableException) {
            return;
        }

        if ($exception instanceof SocialPublishException && $exception->isLimit()) {
            return;
        }

        RedactedError::report($exception);
    }

    private function nextSyncAt(SocialAccount $account, InboxSyncState $state, InboxSyncRead $result): CarbonInterface
    {
        return match ($result->outcome) {
            SyncOutcome::WaitingForLimit => $result->retryAt,
            SyncOutcome::StoppedAtBudget => now(),
            SyncOutcome::CaughtUp, SyncOutcome::Unfunded, SyncOutcome::Failed, SyncOutcome::FailedUnfunded => now()->addMinutes(self::pollMinutes($account, $this->kind, $state)),
        };
    }

    private static function readSyncError(InboxSyncRead $result): ?SyncError
    {
        if ($result->outcome === SyncOutcome::Unfunded) {
            return SyncError::Unfunded;
        }

        return null;
    }

    /**
     * A sync killed by its timeout keeps nothing it read, so the state records
     * why and backs off like any other failure instead of retrying every minute.
     */
    public function failed(?Throwable $exception): void
    {
        $state = InboxSyncState::query()->where('social_account_id', $this->socialAccountId)->where('kind', $this->kind)->first();

        if ($state && $exception) {
            $this->recordFailure($state, $exception, null);
        }
    }

    /**
     * Meta webhooks are the realtime source: while a kind received one in
     * the last day, its poll only reconciles (every 6 hours by default);
     * otherwise it polls at the network's fast cadence.
     */
    public static function pollMinutes(SocialAccount $account, ConversationKind $kind, ?InboxSyncState $state = null): int
    {
        if ($state?->receivesWebhooks() && app(InboxDrivers::class)->forPlatform($account->platform) instanceof ReceivesInboxWebhooks) {
            return (int) config('trypost.inbox.webhook_reconcile_minutes');
        }

        $platform = $account->platform->value;
        $minutes = (int) config("trypost.inbox.poll_minutes.{$platform}", self::DEFAULT_POLL_MINUTES);

        if ($kind !== ConversationKind::DirectMessage) {
            return $minutes;
        }

        return (int) config("trypost.inbox.poll_minutes.messages.{$platform}", $minutes);
    }

    /**
     * Bluesky hosts and Mastodon instances limit per IP, which inbox polls
     * share with analytics: a poll spends the same per-host counter and, when
     * it is spent, comes back once it frees up.
     */
    private function hostGuardSpent(SocialAccount $account, InboxSyncState $state): bool
    {
        $guard = AnalyticsRateLimits::sharedHostGuard($account);

        if (! $guard) {
            return false;
        }

        if (RateLimiter::tooManyAttempts(data_get($guard, 'key'), data_get($guard, 'limit.maxAttempts'))) {
            $state->forceFill(['next_sync_at' => now()->addSeconds(max(1, RateLimiter::availableIn(data_get($guard, 'key'))))])->save();

            return true;
        }

        RateLimiter::hit(data_get($guard, 'key'), data_get($guard, 'limit.decaySeconds'));

        return false;
    }

    private function countHostRequests(SocialAccount $account): void
    {
        $guard = AnalyticsRateLimits::sharedHostGuard($account);

        if ($guard) {
            app(HostRequests::class)->count(data_get($guard, 'host'));
        }
    }

    /**
     * The poll already spent one hit to start, so each further request it
     * sent to the host spends one more.
     */
    private function spendHostRequests(SocialAccount $account): void
    {
        $guard = AnalyticsRateLimits::sharedHostGuard($account);
        $sent = app(HostRequests::class)->stop();

        if ($guard && $sent > 1) {
            RateLimiter::increment(data_get($guard, 'key'), data_get($guard, 'limit.decaySeconds'), $sent - 1);
        }
    }

    /**
     * The network turned the channel's messages off (an owner setting): a
     * known state, checked again at the normal cadence and never reported.
     */
    private function recordMessagesUnavailable(SocialAccount $account, InboxSyncState $state): void
    {
        $state->forceFill([
            'last_error' => DeliveryError::MessagesUnavailable->value,
            'sync_error' => SyncError::MessagesUnavailable,
            'next_sync_at' => now()->addMinutes(self::pollMinutes($account, $this->kind, $state)),
        ])->save();
    }

    /**
     * A Meta permission error, read by its documented code, means the channel
     * lost a permission: reconnecting is what fixes it.
     */
    private static function errorCategory(SocialAccount $account, Throwable $exception): ?SyncError
    {
        if (! collect(self::GRAPH_PLATFORMS)->containsStrict($account->platform)) {
            return null;
        }

        if (! self::isGraphPermissionError($exception)) {
            return null;
        }

        return SyncError::PermissionMissing;
    }

    private static function isGraphPermissionError(Throwable $exception): bool
    {
        if ($exception instanceof AnalyticsCollectionException) {
            return $exception->category === CollectionError::Permission;
        }

        if (! $exception instanceof SocialPublishException) {
            return false;
        }

        $body = json_decode((string) $exception->rawResponse, true);

        return GraphError::isPermissionDenied(is_array($body) ? $body : null);
    }

    private function recordFailure(InboxSyncState $state, Throwable $exception, ?SyncError $category): void
    {
        $failures = $state->consecutive_failures + 1;
        $state->forceFill([
            'consecutive_failures' => $failures,
            'last_error' => RedactedError::message($exception),
            'sync_error' => $category,
            'next_sync_at' => self::retryAt($exception, $failures),
        ])->save();
    }

    /**
     * Doubles the wait with each failure in a row, up to an hour, unless the
     * network asked for a later retry.
     */
    private static function retryAt(Throwable $exception, int $failures): CarbonInterface
    {
        $backoff = now()->addMinutes(min(self::MAX_BACKOFF_MINUTES, 2 ** $failures));
        $networkRetryAt = $exception instanceof SocialPublishException ? $exception->retryAt : null;

        if (blank($networkRetryAt) || ! $networkRetryAt->greaterThan($backoff)) {
            return $backoff;
        }

        return $networkRetryAt;
    }
}
