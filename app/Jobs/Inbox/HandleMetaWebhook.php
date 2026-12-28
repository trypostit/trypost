<?php

declare(strict_types=1);

namespace App\Jobs\Inbox;

use App\Actions\Inbox\HideInboxMessages;
use App\Actions\Inbox\ReactToInboxMessages;
use App\Actions\Inbox\RemoveInboxMessages;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\InboxReaction;
use App\Dto\Inbox\InboxWebhookEvents;
use App\Dto\Inbox\IncomingMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MetaWebhookField;
use App\Enums\Inbox\MetaWebhookObject;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\TokenExpiredException;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Drivers\InstagramFacebookInboxDriver;
use App\Services\Inbox\Drivers\InstagramInboxDriver;
use App\Services\Inbox\Drivers\InstagramLoginInboxDriver;
use App\Services\Inbox\Drivers\ThreadsInboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Services\Inbox\Meta\MetaDirectMessages;
use App\Support\Inbox\PlatformIdHash;
use App\Support\Inbox\RedactedError;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Routes one Meta delivery (Page `feed` and `mention`, Instagram `comments`,
 * `live_comments` and `mentions`, `messaging` events of Messenger and Instagram, Threads
 * `replies`, `mentions` and `delete`) to every channel that
 * connected the identity it is about, so the same Page connected in two
 * workspaces lands in both inboxes.
 *
 * @see https://developers.facebook.com/docs/graph-api/webhooks/reference/page/
 * @see https://developers.facebook.com/docs/graph-api/webhooks/reference/instagram
 * @see https://developers.facebook.com/docs/threads/webhooks
 */
class HandleMetaWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    private const array INSTAGRAM_COMMENT_FIELDS = [MetaWebhookField::Comments, MetaWebhookField::LiveComments];

    private const string FEED_COMMENT_ITEM = 'comment';

    private const array CHANGE_FIELDS = [
        MetaWebhookField::Feed,
        MetaWebhookField::Mention,
        MetaWebhookField::Mentions,
        MetaWebhookField::Comments,
        MetaWebhookField::LiveComments,
    ];

    private const array THREADS_FIELDS = [MetaWebhookField::Replies, MetaWebhookField::Mentions, MetaWebhookField::Delete];

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * The channels a retry stores the delivery for; null stores it for every
     * channel it is about.
     *
     * @var list<string>|null
     */
    public ?array $retriedAccountIds = null;

    /** @param array<string, mixed> $payload */
    public function __construct(public array $payload)
    {
        $this->onQueue('inbox');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $accountIds
     */
    public static function retryFor(array $payload, array $accountIds): self
    {
        $job = new self($payload);
        $job->retriedAccountIds = $accountIds;

        return $job;
    }

    /** @param array<string, mixed> $payload */
    public static function isRelevant(array $payload): bool
    {
        $entries = collect((array) data_get($payload, 'entry', []));

        if ($entries->flatMap(fn (mixed $entry): array => (array) data_get($entry, 'messaging', []))->isNotEmpty()) {
            return true;
        }

        $changes = $entries->flatMap(fn (mixed $entry): array => (array) data_get($entry, 'changes', []));

        if ($changes->contains(fn (mixed $change): bool => self::isRelevantChange((array) $change))) {
            return true;
        }

        return collect(self::THREADS_FIELDS)->contains(fn (MetaWebhookField $field): bool => filled(self::threadsValues($payload, $field)));
    }

    /** @param array<string, mixed> $change */
    private static function isRelevantChange(array $change): bool
    {
        $field = MetaWebhookField::tryFrom((string) data_get($change, 'field'));

        if ($field === MetaWebhookField::Feed) {
            return data_get($change, 'value.item') === self::FEED_COMMENT_ITEM;
        }

        return collect(self::CHANGE_FIELDS)->containsStrict($field);
    }

    public function handle(): void
    {
        /** @var array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}> $routed */
        $routed = [];

        foreach ((array) data_get($this->payload, 'entry', []) as $entry) {
            $this->routeMessaging($routed, (array) $entry);
            $this->routeChanges($routed, (array) $entry);
        }

        $this->routeThreadsReplies($routed);
        $this->routeThreadsMentions($routed);
        $this->routeThreadsDeletes($routed);

        $this->storeRouted($routed);
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     * @param  array<string, mixed>  $entry
     */
    private function routeMessaging(array &$routed, array $entry): void
    {
        $events = (array) data_get($entry, 'messaging', []);

        if (blank($events)) {
            return;
        }

        $object = MetaWebhookObject::tryFrom((string) data_get($this->payload, 'object'));

        if (blank($object)) {
            return;
        }

        $accounts = $this->messagingAccounts($object, (string) data_get($entry, 'id'));
        $time = (int) data_get($entry, 'time', now()->getTimestamp());

        foreach ($events as $event) {
            $this->route($routed, $accounts,
                fn (SocialAccount $account): InboxWebhookEvents => self::directMessageEvents($account, (array) $event),
                self::messagingEventTime((array) $event, $time));
        }
    }

    /**
     * The `instagram` object's channels are only ever Instagram accounts, by
     * either connection method (SocialAccount::scopeInstagramIdentity()).
     */
    private static function instagramDriver(SocialAccount $account): InstagramInboxDriver
    {
        if ($account->platform === Platform::InstagramFacebook) {
            return app(InstagramFacebookInboxDriver::class);
        }

        return app(InstagramLoginInboxDriver::class);
    }

    /** @param array<string, mixed> $event */
    private static function directMessageEvents(SocialAccount $account, array $event): InboxWebhookEvents
    {
        if (! collect(app(InboxDrivers::class)->enabledKinds($account))->containsStrict(ConversationKind::DirectMessage)) {
            return new InboxWebhookEvents;
        }

        return app(MetaDirectMessages::class)->webhookEvents($account, $event);
    }

    /** @param array<string, mixed> $event */
    private static function messagingEventTime(array $event, int $entryTime): CarbonImmutable
    {
        if (blank(data_get($event, 'timestamp'))) {
            return CarbonImmutable::createFromTimestamp($entryTime);
        }

        return CarbonImmutable::createFromTimestampMs((int) data_get($event, 'timestamp'));
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     * @param  array<string, mixed>  $entry
     */
    private function routeChanges(array &$routed, array $entry): void
    {
        $entryId = (string) data_get($entry, 'id');
        $time = (int) data_get($entry, 'time', now()->getTimestamp());
        $observedAt = CarbonImmutable::createFromTimestamp($time);
        $object = MetaWebhookObject::tryFrom((string) data_get($this->payload, 'object'));

        if (blank($object)) {
            return;
        }

        foreach ((array) data_get($entry, 'changes', []) as $change) {
            $value = (array) data_get($change, 'value', []);
            $field = MetaWebhookField::tryFrom((string) data_get($change, 'field'));

            if (blank($field)) {
                continue;
            }

            match ($object) {
                MetaWebhookObject::Page => $this->routePageChange($routed, $entryId, $field, $value, $observedAt),
                MetaWebhookObject::Instagram => $this->routeInstagramChange($routed, $entryId, $field, $value, $time, $observedAt),
            };
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     * @param  array<string, mixed>  $value
     */
    private function routePageChange(array &$routed, string $entryId, MetaWebhookField $field, array $value, CarbonImmutable $observedAt): void
    {
        if ($field === MetaWebhookField::Feed && data_get($value, 'item') === self::FEED_COMMENT_ITEM) {
            $this->route($routed, $this->accounts(fn (Builder $query) => $query->facebookPage($entryId)),
                fn (SocialAccount $account): InboxWebhookEvents => app(FacebookInboxDriver::class)->webhookEvents($account, $value), $observedAt);
        }

        if ($field === MetaWebhookField::Mention) {
            $this->route($routed, $this->accounts(fn (Builder $query) => $query->facebookPage($entryId)),
                fn (SocialAccount $account): InboxWebhookEvents => app(FacebookInboxDriver::class)->mentionWebhookEvents($account, $value), $observedAt);
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     * @param  array<string, mixed>  $value
     */
    private function routeInstagramChange(array &$routed, string $entryId, MetaWebhookField $field, array $value, int $time, CarbonImmutable $observedAt): void
    {
        if (collect(self::INSTAGRAM_COMMENT_FIELDS)->containsStrict($field)) {
            $this->route($routed, $this->accounts(fn (Builder $query) => $query->instagramIdentity($entryId)),
                fn (SocialAccount $account): InboxWebhookEvents => self::instagramDriver($account)->webhookEvents($account, $value, $time), $observedAt);
        }

        if ($field === MetaWebhookField::Mentions) {
            $this->route($routed, $this->accounts(fn (Builder $query) => $query
                ->where('platform', Platform::InstagramFacebook)
                ->where('platform_user_id', $entryId)),
                fn (SocialAccount $account): InboxWebhookEvents => app(InstagramFacebookInboxDriver::class)->mentionWebhookEvents($account, $value), $observedAt);
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     */
    private function routeThreadsReplies(array &$routed): void
    {
        foreach (self::threadsValues($this->payload, MetaWebhookField::Replies) as $value) {
            $ownerId = (string) data_get($value, 'root_post.owner_id');

            if (blank($ownerId)) {
                continue;
            }

            $this->route($routed, $this->threadsReplyAccounts($ownerId, $value),
                fn (SocialAccount $account): InboxWebhookEvents => app(ThreadsInboxDriver::class)->webhookEvents($account, $value),
                $this->threadsObservedAt());
        }
    }

    /**
     * @param  array<string, mixed>  $value
     * @return Collection<int, SocialAccount>
     */
    private function threadsReplyAccounts(string $ownerId, array $value): Collection
    {
        $accounts = $this->accounts(fn (Builder $query) => $query
            ->where('platform', Platform::Threads)
            ->where('platform_user_id', $ownerId));

        if ($accounts->isNotEmpty() || blank(data_get($value, 'replied_to.id'))) {
            return $accounts;
        }

        return $this->accounts(fn (Builder $query) => $query
            ->where('platform', Platform::Threads)
            ->whereIn('id', InboxMessage::query()
                ->wherePlatformId((string) data_get($value, 'replied_to.id'))
                ->select('social_account_id')));
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     */
    private function routeThreadsMentions(array &$routed): void
    {
        $targetId = (string) data_get($this->payload, 'target_id');

        if (blank($targetId)) {
            return;
        }

        foreach (self::threadsValues($this->payload, MetaWebhookField::Mentions) as $value) {
            $this->route($routed, $this->accounts(fn (Builder $query) => $query
                ->where('platform', Platform::Threads)
                ->where('platform_user_id', $targetId)),
                fn (SocialAccount $account): InboxWebhookEvents => app(ThreadsInboxDriver::class)->mentionWebhookEvents($account, $value),
                $this->threadsObservedAt());
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     */
    private function routeThreadsDeletes(array &$routed): void
    {
        foreach (self::threadsValues($this->payload, MetaWebhookField::Delete) as $value) {
            $mediaId = (string) data_get($value, 'id');

            if (blank($mediaId)) {
                continue;
            }

            $this->route($routed, $this->accountsStoring(Platform::Threads, $mediaId),
                fn (): InboxWebhookEvents => new InboxWebhookEvents(removedIds: [$mediaId]),
                $this->threadsObservedAt());
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     */
    private function storeRouted(array $routed): void
    {
        $stored = 0;
        $outage = null;
        $unavailable = [];

        foreach ($routed as $route) {
            try {
                $this->store(data_get($route, 'account'), data_get($route, 'events'));
                $stored++;
            } catch (PlatformUnavailableException|QueryException|DeadlockException|ConnectionException $exception) {
                $outage = $exception;
                $unavailable[] = data_get($route, 'account.id');
            }
        }

        if (blank($outage)) {
            return;
        }

        if ($stored === 0) {
            throw $outage;
        }

        dispatch(self::retryFor($this->payload, $unavailable))->delay(now()->addSeconds(Arr::first($this->backoff)));
    }

    /**
     * Each message carries the time Meta reported the event, so an older
     * delivery (Meta keeps no order and retries for 36 hours) never
     * overwrites a newer state. A delivery that brings messages marks their
     * kinds as receiving webhooks, which slows their polls to reconciliation.
     * Meta never sends a delivery it got a 200 for again and polls never see
     * a removal, so a failure that may pass (the network, the database) is
     * left to the job's retries; the writes are idempotent.
     *
     * @param  list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>  $events
     */
    private function store(SocialAccount $account, array $events): void
    {
        try {
            $messages = [];
            $removed = [];
            $reactions = [];
            $hidden = [];
            $shown = [];

            foreach ($events as $event) {
                $result = data_get($event, 'read')($account);
                $messages = [...$messages, ...collect($result->messages)->map(fn (IncomingMessage $message): IncomingMessage => $message->withObservedAt(data_get($event, 'at')))->all()];
                $removed = [...$removed, ...$result->removedIds];
                $reactions = [...$reactions, ...collect($result->reactions)->map(fn (InboxReaction $reaction): InboxReaction => $reaction->withObservedAt(data_get($event, 'at')))->all()];
                $hidden = [...$hidden, ...$result->hiddenIds];
                $shown = [...$shown, ...$result->shownIds];
            }

            $kinds = app(InboxDrivers::class)->enabledKinds($account);
            $messages = collect($messages)->filter(fn (IncomingMessage $message): bool => collect($kinds)->containsStrict($message->kind))->values()->all();

            InboxSyncState::recordWebhook($account, collect($messages)->map(fn (IncomingMessage $message): ConversationKind => $message->kind)->all());
            UpsertInboxMessages::execute($account, $messages);
            RemoveInboxMessages::execute($account, $removed);
            ReactToInboxMessages::execute($account, $reactions);
            HideInboxMessages::execute($account, $hidden, true);
            HideInboxMessages::execute($account, $shown, false);
        } catch (TokenExpiredException $exception) {
            $account->markAsTokenExpired($exception->getMessage());
        } catch (PlatformUnavailableException|QueryException|DeadlockException|ConnectionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            RedactedError::report($exception);
        }
    }

    /**
     * @param  array<string, array{account: SocialAccount, events: list<array{read: Closure(SocialAccount): InboxWebhookEvents, at: CarbonImmutable}>}>  $routed
     * @param  Collection<int, SocialAccount>  $accounts
     * @param  Closure(SocialAccount): InboxWebhookEvents  $events
     */
    private function route(array &$routed, Collection $accounts, Closure $events, CarbonImmutable $observedAt): void
    {
        foreach ($accounts as $account) {
            if (filled($this->retriedAccountIds) && ! collect($this->retriedAccountIds)->containsStrict($account->id)) {
                continue;
            }

            $routed[$account->id] ??= ['account' => $account, 'events' => []];
            $routed[$account->id]['events'][] = ['read' => $events, 'at' => $observedAt];
        }
    }

    private function threadsObservedAt(): CarbonImmutable
    {
        $time = data_get($this->payload, 'time');

        return is_numeric($time) ? CarbonImmutable::createFromTimestamp((int) $time) : CarbonImmutable::now();
    }

    /**
     * The channels a `messaging` entry is about: the Page for Messenger, the
     * Instagram account for both Instagram connection methods.
     *
     * @return Collection<int, SocialAccount>
     */
    private function messagingAccounts(MetaWebhookObject $object, string $entryId): Collection
    {
        return match ($object) {
            MetaWebhookObject::Page => $this->accounts(fn (Builder $query) => $query->facebookPage($entryId)),
            MetaWebhookObject::Instagram => $this->accounts(fn (Builder $query) => $query->instagramIdentity($entryId)),
        };
    }

    /**
     * @param  Closure(Builder<SocialAccount>): mixed  $identity
     * @return Collection<int, SocialAccount>
     */
    private function accounts(Closure $identity): Collection
    {
        $query = SocialAccount::query()->connected()->with('workspace.account.subscriptions');
        $identity($query);

        return $query->get()->filter(fn (SocialAccount $account): bool => $account->syncsInbox())->values();
    }

    /**
     * The channels keeping a copy of a message: a reply deleted by its author
     * is gone for every channel that stored it, the author's own (where it is
     * the reply sent) and the one it answered (where it is a comment or a
     * mention), so each is told even though Meta tells only the author.
     *
     * @return Collection<int, SocialAccount>
     */
    private function accountsStoring(Platform $platform, string $platformMessageId): Collection
    {
        $hash = PlatformIdHash::of($platformMessageId);

        return $this->accounts(fn (Builder $query) => $query
            ->where('platform', $platform)
            ->where(fn (Builder $stored) => $stored
                ->whereIn('id', InboxMessage::query()->where('platform_message_hash', $hash)->select('social_account_id'))
                ->orWhereIn('id', InboxPendingMessage::query()->where('platform_message_hash', $hash)->select('social_account_id'))));
    }

    /**
     * Threads sends `values` as one object; a list of them is accepted too.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private static function threadsValues(array $payload, MetaWebhookField $field): array
    {
        $values = data_get($payload, 'values');

        if (! is_array($values)) {
            return [];
        }

        if (! Arr::isList($values)) {
            $values = [$values];
        }

        return collect($values)
            ->filter(fn (mixed $item): bool => is_array($item) && data_get($item, 'field') === $field->value)
            ->map(fn (array $item): array => (array) data_get($item, 'value', []))
            ->values()
            ->all();
    }
}
