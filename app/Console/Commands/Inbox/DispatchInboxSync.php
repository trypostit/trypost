<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Platform;
use App\Features\Inbox;
use App\Jobs\Inbox\ImportInboxPost;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\Account;
use App\Models\InboxPendingMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\ReceivesInboxWebhooks;
use App\Services\Inbox\InboxDrivers;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Pennant\Feature;

class DispatchInboxSync extends Command
{
    protected $signature = 'inbox:dispatch-sync';

    protected $description = 'Queue an inbox sync for every connected channel that is due';

    /**
     * A channel without the inbox permissions (or a kind it lacks the scope
     * for) is looked at again only after this long; connecting it again or a
     * scope change clears the wait (DispatchInboxBackfill, SocialAccountObserver).
     * An account without app access or the inbox flag is looked at every hour.
     */
    public const int NO_ACCESS_RECHECK_HOURS = 24;

    private const int CHUNK = 200;

    public function handle(InboxDrivers $drivers): int
    {
        $platforms = Platform::inboxNetworkValues();

        if (blank($platforms)) {
            return self::SUCCESS;
        }

        SocialAccount::query()
            ->connected()
            ->whereIn('platform', $platforms)
            ->where(function (Builder $query) use ($platforms, $drivers): void {
                $query->whereDoesntHave('inboxSyncStates');

                foreach ($platforms as $platform) {
                    $query->orWhere(fn (Builder $network) => $network
                        ->where('platform', $platform)
                        ->whereHas('inboxSyncStates', fn (Builder $states) => $states->due()->whereIn('kind', $drivers->supportedKinds(Platform::from($platform)))));
                }
            })
            ->with(['inboxSyncStates', 'workspace.account.subscriptions'])
            ->chunkById(self::CHUNK, function (Collection $accounts) use ($drivers): void {
                Feature::for($accounts->map(fn (SocialAccount $account): ?Account => $account->workspace?->account)->filter()->unique('id')->values()->all())
                    ->loadMissing([Inbox::class]);

                $accounts->each(fn (SocialAccount $account) => self::syncAccount($account, $drivers));
            });

        self::resumePendingImports();

        return self::SUCCESS;
    }

    /**
     * Comments waiting for their post keep their import queued even when its
     * job was lost: ImportInboxPost is unique per post, so a running one is
     * never doubled.
     */
    private static function resumePendingImports(): void
    {
        InboxPendingMessage::query()
            ->where('created_at', '>=', now()->subDays(InboxPendingMessage::KEEP_DAYS))
            ->select(['social_account_id', 'platform_post_id'])
            ->distinct()
            ->orderBy('social_account_id')
            ->orderBy('platform_post_id')
            ->get()
            ->each(fn (InboxPendingMessage $pending) => ImportInboxPost::dispatch($pending->social_account_id, $pending->platform_post_id));
    }

    private static function syncAccount(SocialAccount $account, InboxDrivers $drivers): void
    {
        if (! $account->hasInboxCommentAccess()) {
            self::postpone($account, $drivers->supportedKinds($account->platform), now()->addHours(self::NO_ACCESS_RECHECK_HOURS));

            return;
        }

        if (! $account->workspace?->account?->features()->active(Inbox::class)) {
            self::postpone($account, $drivers->supportedKinds($account->platform), now()->addHour());

            return;
        }

        $kinds = collect($drivers->enabledKinds($account));

        self::postpone(
            $account,
            collect($drivers->supportedKinds($account->platform))->reject(fn (ConversationKind $kind): bool => $kinds->containsStrict($kind))->values()->all(),
            now()->addHours(self::NO_ACCESS_RECHECK_HOURS),
        );

        $backfilled = $account->inboxSyncStates->contains(fn (InboxSyncState $state): bool => $kinds->containsStrict($state->kind) && filled($state->backfilled_at));

        if ($drivers->forPlatform($account->platform) instanceof ReceivesInboxWebhooks && $backfilled && blank(self::stateOf($account, ConversationKind::Comment)?->webhook_subscribed_at)) {
            SubscribeInboxWebhooks::dispatch($account->id);
        }

        foreach ($kinds as $kind) {
            $state = self::stateOf($account, $kind);

            if ($state?->isWaiting()) {
                continue;
            }

            $state = InboxSyncState::query()->updateOrCreate(
                ['social_account_id' => $account->id, 'kind' => $kind],
                ['next_sync_at' => now()->addMinutes(SyncInboxAccount::pollMinutes($account, $kind, $state))],
            );

            SyncInboxAccount::dispatch($account->id, $kind, blank($state->backfilled_at));
        }
    }

    private static function stateOf(SocialAccount $account, ConversationKind $kind): ?InboxSyncState
    {
        return $account->inboxSyncStates->first(fn (InboxSyncState $state): bool => $state->kind === $kind);
    }

    /** @param array<int, ConversationKind> $kinds */
    private static function postpone(SocialAccount $account, array $kinds, CarbonInterface $until): void
    {
        foreach ($kinds as $kind) {
            if (self::stateOf($account, $kind)?->isWaiting()) {
                continue;
            }

            InboxSyncState::query()->updateOrCreate(
                ['social_account_id' => $account->id, 'kind' => $kind],
                ['next_sync_at' => $until],
            );
        }
    }
}
