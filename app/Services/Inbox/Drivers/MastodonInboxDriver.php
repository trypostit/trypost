<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\MastodonConversationsCursor;
use App\Dto\Inbox\MastodonConversationsRead;
use App\Dto\Inbox\MastodonFeedCursor;
use App\Dto\Inbox\MastodonFeedPage;
use App\Dto\Inbox\MastodonFeeds;
use App\Dto\Inbox\MastodonThreadRead;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Media\Type as MediaType;
use App\Exceptions\Inbox\UndeclaredConversationKindException;
use App\Exceptions\Social\MastodonPublishException;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\InboxHttpClient;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\SendsWithSocialTimeout;
use App\Support\Inbox\DeliveryAttempt;
use App\Support\Inbox\FailedReads;
use App\Support\Inbox\MastodonContextBudget;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Replies and mentions on the channel's statuses, and its 1:1 private
 * mentions (direct visibility), read as conversations.
 *
 * @see https://docs.joinmastodon.org/methods/notifications/
 * @see https://docs.joinmastodon.org/methods/statuses/
 * @see https://docs.joinmastodon.org/methods/conversations/
 */
class MastodonInboxDriver implements DirectMessageDriver, InboxDriver, SendsWithSocialTimeout
{
    use InboxHttpClient;

    /** Statuses Mastodon answers for a status that no longer exists; any other failure is retried. */
    /**
     * The direct message visibility, kept out of App\Enums\Mastodon\Visibility so a post can never be published with it.
     */
    private const string DIRECT_VISIBILITY = 'direct';

    private const array GONE_STATUSES = ['404', '410'];

    private const array MEDIA_ATTACHMENT_TYPES = ['image', 'video', 'gifv'];

    private const int TRANSIENT_RETRY_MINUTES = 5;

    private const int NOTIFICATIONS_PAGE_SIZE = 80;

    private const int STATUSES_PAGE_SIZE = 40;

    private const int MAX_PAGES = 10;

    private const int CONVERSATIONS_PAGE_SIZE = 40;

    /**
     * Mastodon allows 300 requests per 5 minutes per account and, separately,
     * 300 per 5 minutes per IP (shared by every channel of the instance, see
     * AnalyticsRateLimits); a poll reads at most this many threads and leaves
     * the rest in the cursor's backlog.
     *
     * @see https://docs.joinmastodon.org/api/rate-limits/
     */
    public const int MAX_CONTEXT_CALLS = 60;

    private const int MAX_BACKLOG = 400;

    /**
     * A status that keeps failing for a reason other than being gone or a
     * rate limit is read again at most this many polls, then dropped and
     * reported once, so it can never hold the backlog forever.
     */
    private const int MAX_ATTEMPTS = 5;

    private const int RATE_LIMIT_WINDOW_MINUTES = 5;

    private const array REPLY_VISIBILITIES = ['public', 'unlisted', 'private'];

    /** @return list<ConversationKind> */
    public function conversationKinds(): array
    {
        return [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage];
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        return match ($kind) {
            ConversationKind::Comment => $this->pollComments($account, MastodonFeedCursor::from($cursor), $since),
            ConversationKind::Mention => $this->pollMentions($account, MastodonFeedCursor::from($cursor), $since),
            ConversationKind::DirectMessage => $this->pollDirectMessages($account, MastodonConversationsCursor::from($cursor, $since)),
            ConversationKind::Review => throw UndeclaredConversationKindException::for(self::class, $kind),
        };
    }

    private function pollComments(SocialAccount $account, MastodonFeedCursor $place, CarbonImmutable $since): InboxSyncRead
    {
        $feeds = $this->readFeeds($account, $place, $since);
        $failures = new FailedReads(self::MAX_ATTEMPTS, $place->attempts);
        $read = $this->readCommentThreads($account, $this->commentCandidates($place, $feeds), $failures);

        return self::syncRead($read->messages, $place->afterRead($feeds, $read->backlog, $failures)->toString(), $read->retryAt);
    }

    private function readFeeds(SocialAccount $account, MastodonFeedCursor $place, CarbonImmutable $since): MastodonFeeds
    {
        $instance = $account->mastodon_instance;

        $notifications = $this->feed(
            $account,
            "{$instance}/api/v1/notifications",
            ['types[]' => 'mention', 'limit' => self::NOTIFICATIONS_PAGE_SIZE],
            $place->notifications,
            $since,
        );
        $statuses = $this->feed(
            $account,
            "{$instance}/api/v1/accounts/{$account->platform_user_id}/statuses",
            ['exclude_reblogs' => 'true', 'limit' => self::STATUSES_PAGE_SIZE],
            $place->statuses,
            $since,
        );

        return new MastodonFeeds($notifications->items, $statuses->items, $notifications->newestId, $statuses->newestId);
    }

    /**
     * The backlog first, then every public reply the feeds brought.
     *
     * @return Collection<int, string>
     */
    private function commentCandidates(MastodonFeedCursor $place, MastodonFeeds $feeds): Collection
    {
        $replies = self::notifiedStatuses($feeds)
            ->concat($feeds->statuses)
            ->filter(fn (array $status): bool => self::isThreadReply($status))
            ->map(fn (array $status): string => (string) data_get($status, 'id'));

        return collect($place->backlog)->concat($replies)->unique()->values();
    }

    /**
     * Reads the thread of each candidate the channel started, two context
     * calls each (the reply's, for its root, then the root's, for the whole
     * thread), until the call budget, a limit or a failure stops the poll.
     *
     * @param  Collection<int, string>  $candidates
     */
    private function readCommentThreads(SocialAccount $account, Collection $candidates, FailedReads $failures): MastodonThreadRead
    {
        $messages = [];
        $handled = [];
        $budget = new MastodonContextBudget(self::MAX_CONTEXT_CALLS);

        foreach ($candidates as $index => $id) {
            if (Arr::exists($handled, $id)) {
                continue;
            }

            if ($budget->isSpent()) {
                return MastodonThreadRead::stoppedBefore(collect($messages)->values()->all(), self::backlog($candidates, $index, $handled));
            }

            try {
                $budget->spend();
                $root = $this->channelRoot($account, $id, $handled);

                if (blank($root)) {
                    $handled[$id] = true;

                    continue;
                }

                if ($budget->isSpent()) {
                    return MastodonThreadRead::stoppedBefore(collect($messages)->values()->all(), self::backlog($candidates, $index, $handled));
                }

                $budget->spend();
                $descendants = (array) data_get($this->context($account, $account->mastodon_instance, (string) data_get($root, 'id')), 'descendants', []);
            } catch (MastodonPublishException|ConnectionException $exception) {
                if ($this->dropsAfter($exception, $id, $failures)) {
                    $handled[$id] = true;

                    continue;
                }

                return MastodonThreadRead::stoppedUntil(collect($messages)->values()->all(), self::backlog($candidates, $index, $handled), self::stopsUntil($exception));
            }

            $failures->forget($id);
            $handled[$id] = true;
            $handled[(string) data_get($root, 'id')] = true;

            foreach ($descendants as $descendant) {
                $handled[(string) data_get($descendant, 'id')] = true;
            }

            foreach ($this->threadMessages($account, $root, $descendants) as $statusId => $message) {
                $messages[$statusId] = $message;
            }
        }

        return MastodonThreadRead::complete(collect($messages)->values()->all());
    }

    /**
     * The root of the reply's thread, when the channel started it and no
     * reply read before already brought that thread.
     *
     * @param  array<string, true>  $handled
     * @return array<string, mixed>|null
     */
    private function channelRoot(SocialAccount $account, string $replyId, array $handled): ?array
    {
        $root = data_get($this->context($account, $account->mastodon_instance, $replyId), 'ancestors.0');

        if (! is_array($root) || (string) data_get($root, 'account.id') !== $account->platform_user_id) {
            return null;
        }

        if (Arr::exists($handled, (string) data_get($root, 'id'))) {
            return null;
        }

        return $root;
    }

    /**
     * @param  array<string, mixed>  $root
     * @param  array<int, array<string, mixed>>  $descendants
     * @return array<string, IncomingMessage>
     */
    private function threadMessages(SocialAccount $account, array $root, array $descendants): array
    {
        $subject = $this->subject($root);

        return collect($descendants)
            ->reject(fn (array $status): bool => self::isDirect($status))
            ->mapWithKeys(fn (array $status): array => [(string) data_get($status, 'id') => $this->commentToMessage($account, $status, $subject, (string) data_get($root, 'id'))])
            ->all();
    }

    /**
     * Mentions of the channel outside its own threads, each its own
     * conversation, plus the replies under them: a mention answering a stored
     * message and the channel's own answers join that message's conversation.
     * A reply to one of the channel's statuses, or inside a thread the channel
     * started, belongs to the comment poll. Direct statuses are messages, not
     * mentions.
     *
     * @see https://docs.joinmastodon.org/methods/notifications/
     * @see https://docs.joinmastodon.org/entities/Status/#visibility
     */
    private function pollMentions(SocialAccount $account, MastodonFeedCursor $place, CarbonImmutable $since): InboxSyncRead
    {
        $feeds = $this->readFeeds($account, $place, $since);
        $mentions = $this->notifiedMentions($account, $feeds);
        $ownReplies = $feeds->statuses->filter(fn (array $status): bool => self::isThreadReply($status))->values();
        $stored = $this->storedMentionParents($account, $mentions->concat($ownReplies)->map(fn (array $status): string => (string) data_get($status, 'in_reply_to_id'))->filter()->values());
        $failures = new FailedReads(self::MAX_ATTEMPTS, $place->attempts);
        $read = $this->readMentions($account, $place, $mentions, $stored, $failures);
        $answers = $this->mentionAnswers($ownReplies, $stored, $read->messages);

        return self::syncRead([...$read->messages, ...$answers], $place->afterRead($feeds, $read->backlog, $failures)->toString(), $read->retryAt);
    }

    /**
     * The statuses of the mention notifications others wrote, once each.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function notifiedMentions(SocialAccount $account, MastodonFeeds $feeds): Collection
    {
        return self::notifiedStatuses($feeds)
            ->filter(fn (array $status): bool => filled(data_get($status, 'id')) && self::isMentionOf($account, $status))
            ->unique(fn (array $status): string => (string) data_get($status, 'id'))
            ->values();
    }

    /**
     * Reads the backlog, then the new mentions, until the call budget, a
     * limit or a failure; what is left goes back to the backlog.
     *
     * @param  Collection<int, array<string, mixed>>  $mentions
     * @param  array<string, string>  $stored
     */
    private function readMentions(SocialAccount $account, MastodonFeedCursor $place, Collection $mentions, array $stored, FailedReads $failures): MastodonThreadRead
    {
        $mentionIds = $mentions->map(fn (array $status): string => (string) data_get($status, 'id'));
        $fetched = $mentions->keyBy(fn (array $status): string => (string) data_get($status, 'id'));
        $queue = collect($place->backlog)
            ->reject(fn (string $id): bool => $mentionIds->containsStrict($id))
            ->concat($mentionIds)
            ->values();
        $messages = [];
        $backlog = [];
        $budget = new MastodonContextBudget(self::MAX_CONTEXT_CALLS);
        $retryAt = null;

        foreach ($queue as $id) {
            if (filled($retryAt) || $budget->isSpent()) {
                $backlog[] = $id;

                continue;
            }

            try {
                $fromFeed = $fetched->has($id);
                $status = $fetched->get($id) ?? $this->status($account, $id, $budget);

                if ($status === null) {
                    continue;
                }

                $parentId = (string) data_get($status, 'in_reply_to_id');

                if (! $fromFeed && filled($parentId) && ! Arr::exists($stored, $parentId)) {
                    $stored += $this->storedMentionParents($account, collect([$parentId]));
                }

                if (filled($parentId) && ! Arr::exists($stored, $parentId)) {
                    if ((string) data_get($status, 'in_reply_to_account_id') === $account->platform_user_id) {
                        continue;
                    }

                    if ($budget->isSpent()) {
                        $backlog[] = $id;

                        continue;
                    }

                    if ($this->isOnOwnThread($account, $id, $budget)) {
                        continue;
                    }

                    $parentId = '';
                }
            } catch (MastodonPublishException|ConnectionException $exception) {
                if ($this->dropsAfter($exception, $id, $failures)) {
                    continue;
                }

                $retryAt = self::stopsUntil($exception);
                $backlog[] = $id;

                continue;
            }

            if (self::isMentionOf($account, $status)) {
                $messages[] = $this->mentionToMessage($status, filled($parentId) ? $parentId : null, MessageDirection::Inbound);
            }
        }

        $backlog = collect($backlog)->unique()->take(self::MAX_BACKLOG)->values()->all();

        if (filled($retryAt)) {
            return MastodonThreadRead::stoppedUntil($messages, $backlog, $retryAt);
        }

        return MastodonThreadRead::stoppedBefore($messages, $backlog);
    }

    /**
     * The channel's own replies to a stored mention or to one this poll read.
     *
     * @param  Collection<int, array<string, mixed>>  $ownReplies
     * @param  array<string, string>  $stored
     * @param  list<IncomingMessage>  $mentionsRead
     * @return list<IncomingMessage>
     */
    private function mentionAnswers(Collection $ownReplies, array $stored, array $mentionsRead): array
    {
        $readIds = collect($mentionsRead)->map(fn (IncomingMessage $message): string => $message->platformMessageId);

        return $ownReplies
            ->filter(function (array $status) use ($stored, $readIds): bool {
                $parentId = (string) data_get($status, 'in_reply_to_id');

                if (data_get($stored, $parentId) === ConversationKind::Mention->value) {
                    return true;
                }

                return $readIds->containsStrict($parentId);
            })
            ->map(fn (array $status): IncomingMessage => $this->mentionToMessage($status, (string) data_get($status, 'in_reply_to_id'), MessageDirection::Outbound))
            ->values()
            ->all();
    }

    /**
     * A status kept in the backlog, read again. One that is gone is dropped.
     *
     * @return array<string, mixed>|null
     */
    private function status(SocialAccount $account, string $statusId, MastodonContextBudget $budget): ?array
    {
        $budget->spend();

        try {
            return (array) $this->get($account, "{$account->mastodon_instance}/api/v1/statuses/{$statusId}", []);
        } catch (MastodonPublishException $exception) {
            if (self::isGone($exception)) {
                return null;
            }

            throw $exception;
        }
    }

    /**
     * Whether the status sits in a thread the channel started. A status that
     * is gone counts as handled.
     */
    private function isOnOwnThread(SocialAccount $account, string $statusId, MastodonContextBudget $budget): bool
    {
        $budget->spend();

        try {
            $root = data_get($this->context($account, $account->mastodon_instance, $statusId), 'ancestors.0');
        } catch (MastodonPublishException $exception) {
            if (self::isGone($exception)) {
                return true;
            }

            throw $exception;
        }

        return (string) data_get($root, 'account.id') === $account->platform_user_id;
    }

    /**
     * The stored messages among these ids, with the kind of their conversation.
     *
     * @param  Collection<int, string>  $ids
     * @return array<string, string>
     */
    private function storedMentionParents(SocialAccount $account, Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        return InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformIds($ids->all())
            ->with('conversation:id,kind')
            ->get(['id', 'inbox_conversation_id', 'platform_message_id'])
            ->mapWithKeys(fn (InboxMessage $message): array => [$message->platform_message_id => $message->conversation->kind->value])
            ->all();
    }

    /** @param array<string, mixed> $status */
    private function mentionToMessage(array $status, ?string $parentId, MessageDirection $direction): IncomingMessage
    {
        $text = $this->plainText((string) data_get($status, 'content'));
        $media = $this->media((array) data_get($status, 'media_attachments', []));
        $createdAt = CarbonImmutable::parse((string) data_get($status, 'created_at'));
        $url = data_get($status, 'url') ?? data_get($status, 'uri');
        $authorName = data_get($status, 'account.display_name') ?: data_get($status, 'account.username');

        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: new IncomingSubject(
                platformId: (string) data_get($status, 'id'),
                text: $text,
                media: $media,
                url: $url,
                publishedAt: $createdAt,
                remoteId: null,
                participantName: $authorName,
                participantUsername: data_get($status, 'account.acct'),
                participantAvatarUrl: data_get($status, 'account.avatar'),
            ),
            platformMessageId: (string) data_get($status, 'id'),
            platformParentId: $parentId,
            direction: $direction,
            authorPlatformId: (string) data_get($status, 'account.id'),
            authorName: $authorName,
            authorUsername: data_get($status, 'account.acct'),
            authorAvatarUrl: data_get($status, 'account.avatar'),
            body: $text,
            media: $media,
            platformUrl: $url,
            platformCreatedAt: $createdAt,
            meta: Arr::where([
                'visibility' => data_get($status, 'visibility'),
                'spoiler_text' => data_get($status, 'spoiler_text'),
            ], fn (mixed $value): bool => filled($value)),
        );
    }

    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
    {
        $visibility = collect(self::REPLY_VISIBILITIES)->containsStrict(data_get($parent->meta, 'visibility'))
            ? (string) data_get($parent->meta, 'visibility')
            : 'public';

        $response = $this->socialHttp()->withToken($account->access_token)
            ->withHeaders(['Idempotency-Key' => self::idempotencyKey("{$parent->id}:{$text}")])
            ->post("{$account->mastodon_instance}/api/v1/statuses", Arr::where([
                'status' => $text,
                'in_reply_to_id' => $parent->platform_message_id,
                'visibility' => $visibility,
                'spoiler_text' => data_get($parent->meta, 'spoiler_text'),
            ], fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw MastodonPublishException::fromApiResponse($response);
        }

        return new SentMessage(
            platformMessageId: (string) $response->json('id'),
            platformUrl: $response->json('url'),
            platformCreatedAt: CarbonImmutable::parse((string) $response->json('created_at')),
            meta: ['visibility' => $visibility],
        );
    }

    /**
     * 1:1 conversations whose last status is newer than the watermark, read
     * oldest first so a poll stopped by the call budget or the rate limit
     * resumes where it stopped. A conversation with several people is never
     * read.
     */
    private function pollDirectMessages(SocialAccount $account, MastodonConversationsCursor $place): InboxSyncRead
    {
        $stopAt = $place->watermark;
        $failures = new FailedReads(self::MAX_ATTEMPTS, $place->attempts);
        $read = $this->readConversations($account, $this->freshConversations($account, $stopAt), $stopAt, $failures);

        return self::syncRead($read->messages, MastodonConversationsCursor::at($read->newest ?? $stopAt, $failures)->toString(), $read->retryAt);
    }

    /**
     * The 1:1 conversations with a status newer than the watermark, oldest
     * first, as many as one poll reads.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function freshConversations(SocialAccount $account, CarbonImmutable $stopAt): Collection
    {
        $conversations = collect();
        $maxId = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $listed = collect((array) $this->get($account, "{$account->mastodon_instance}/api/v1/conversations", ['limit' => self::CONVERSATIONS_PAGE_SIZE, 'max_id' => $maxId]));
            $fresh = $listed->filter(fn (array $conversation): bool => self::lastStatusAt($conversation)?->gt($stopAt) ?? false);
            $conversations = $conversations->concat($fresh);
            $maxId = (string) data_get($listed->last(), 'last_status.id');

            if ($fresh->count() < $listed->count() || $listed->count() < self::CONVERSATIONS_PAGE_SIZE) {
                break;
            }
        }

        return $conversations
            ->filter(fn (array $conversation): bool => collect((array) data_get($conversation, 'accounts', []))->containsOneItem())
            ->sortBy(fn (array $conversation): float => (float) self::lastStatusAt($conversation)?->format('U.u'))
            ->take(self::MAX_CONTEXT_CALLS)
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $conversations
     */
    private function readConversations(SocialAccount $account, Collection $conversations, CarbonImmutable $stopAt, FailedReads $failures): MastodonConversationsRead
    {
        $messages = [];
        $newest = null;

        foreach ($conversations as $conversation) {
            $conversationId = (string) data_get($conversation, 'id');

            try {
                $context = $this->context($account, $account->mastodon_instance, (string) data_get($conversation, 'last_status.id'));
            } catch (MastodonPublishException|ConnectionException $exception) {
                if ($this->dropsAfter($exception, $conversationId, $failures)) {
                    $newest = self::lastStatusAt($conversation);

                    continue;
                }

                return MastodonConversationsRead::stoppedUntil(collect($messages)->values()->all(), $newest, self::stopsUntil($exception));
            }

            $failures->forget($conversationId);
            foreach ($this->directMessagesIn($account, $conversation, $context, $stopAt) as $statusId => $message) {
                $messages[$statusId] = $message;
            }

            $newest = self::lastStatusAt($conversation);
        }

        return MastodonConversationsRead::complete(collect($messages)->values()->all(), $newest);
    }

    /**
     * The direct statuses of the conversation's thread between the channel
     * and its one participant, newer than the watermark.
     *
     * @param  array<string, mixed>  $conversation
     * @param  array<string, mixed>  $context
     * @return array<string, IncomingMessage>
     */
    private function directMessagesIn(SocialAccount $account, array $conversation, array $context, CarbonImmutable $stopAt): array
    {
        $participant = (array) data_get($conversation, 'accounts.0');
        $people = collect([(string) $account->platform_user_id, (string) data_get($participant, 'id')])->sort()->values()->all();
        $thread = [...(array) data_get($context, 'ancestors', []), (array) data_get($conversation, 'last_status'), ...(array) data_get($context, 'descendants', [])];

        return collect($thread)
            ->filter(fn (array $status): bool => self::isDirect($status)
                && self::peopleOf($status) === $people
                && CarbonImmutable::parse((string) data_get($status, 'created_at'))->gt($stopAt))
            ->mapWithKeys(fn (array $status): array => [(string) data_get($status, 'id') => $this->directStatus($account, (string) data_get($conversation, 'id'), $participant, $status)])
            ->all();
    }

    /** @param array<string, mixed> $conversation */
    private static function lastStatusAt(array $conversation): ?CarbonImmutable
    {
        return NetworkTime::parse(data_get($conversation, 'last_status.created_at'));
    }

    /**
     * Whether a read that failed is dropped instead of stopping the poll: a
     * status that is gone at once, any other failure but a rate limit once it
     * failed MAX_ATTEMPTS polls in a row.
     */
    private function dropsAfter(Throwable $exception, string $id, FailedReads $failures): bool
    {
        if ($exception instanceof MastodonPublishException && self::isGone($exception)) {
            return true;
        }

        if ($exception instanceof MastodonPublishException && $exception->isLimit()) {
            return false;
        }

        return $failures->givesUp($id, $exception);
    }

    private static function isGone(MastodonPublishException $exception): bool
    {
        return collect(self::GONE_STATUSES)->containsStrict($exception->platformErrorCode);
    }

    /**
     * The statuses of the feeds' mention notifications.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function notifiedStatuses(MastodonFeeds $feeds): Collection
    {
        return $feeds->notifications->map(fn (array $notification): array => (array) data_get($notification, 'status', []));
    }

    /** @param array<string, mixed> $status */
    private static function isDirect(array $status): bool
    {
        return data_get($status, 'visibility') === self::DIRECT_VISIBILITY;
    }

    /** @param array<string, mixed> $status */
    private static function isThreadReply(array $status): bool
    {
        return filled(data_get($status, 'in_reply_to_id')) && ! self::isDirect($status);
    }

    /** @param array<string, mixed> $status */
    private static function isMentionOf(SocialAccount $account, array $status): bool
    {
        return ! self::isDirect($status) && (string) data_get($status, 'account.id') !== $account->platform_user_id;
    }

    /**
     * Who a private mention reaches: its author and the accounts it mentions.
     * A status of the thread that also reaches someone else is not part of
     * the 1:1 conversation.
     *
     * @param  array<string, mixed>  $status
     * @return list<string>
     */
    private static function peopleOf(array $status): array
    {
        return collect([(string) data_get($status, 'account.id'), ...collect((array) data_get($status, 'mentions', []))->map(fn (mixed $mention): string => (string) data_get($mention, 'id'))])
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $participant
     * @param  array<string, mixed>  $status
     */
    private function directStatus(SocialAccount $account, string $conversationId, array $participant, array $status): IncomingMessage
    {
        $accountId = (string) data_get($status, 'account.id');

        return new IncomingMessage(
            kind: ConversationKind::DirectMessage,
            subject: new IncomingSubject(
                platformId: $conversationId,
                text: null,
                media: [],
                url: null,
                publishedAt: null,
                remoteId: null,
                participantName: data_get($participant, 'display_name') ?: data_get($participant, 'acct'),
                participantUsername: data_get($participant, 'acct'),
                participantAvatarUrl: data_get($participant, 'avatar'),
            ),
            platformMessageId: (string) data_get($status, 'id'),
            platformParentId: null,
            direction: MessageDirection::fromAuthor($accountId, $account),
            authorPlatformId: $accountId,
            authorName: data_get($status, 'account.display_name') ?: data_get($status, 'account.acct'),
            authorUsername: data_get($status, 'account.acct'),
            authorAvatarUrl: data_get($status, 'account.avatar'),
            body: $this->plainText((string) data_get($status, 'content')),
            media: $this->media((array) data_get($status, 'media_attachments', [])),
            platformUrl: data_get($status, 'url') ?? data_get($status, 'uri'),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($status, 'created_at')),
        );
    }

    /**
     * A private mention answering the conversation's latest status.
     */
    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage
    {
        $latest = $conversation->messages()->whereNotNull('platform_message_id')->whereNull('removed_at')->orderByDesc('platform_created_at')->first();

        $response = $this->socialHttp()->withToken($account->access_token)
            ->withHeaders(['Idempotency-Key' => self::idempotencyKey("{$conversation->id}:{$text}")])
            ->post("{$account->mastodon_instance}/api/v1/statuses", Arr::where([
                'status' => $text,
                'visibility' => self::DIRECT_VISIBILITY,
                'in_reply_to_id' => $latest?->platform_message_id,
            ], fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw MastodonPublishException::fromApiResponse($response);
        }

        return new SentMessage(
            platformMessageId: (string) $response->json('id'),
            platformUrl: $response->json('url'),
            platformCreatedAt: CarbonImmutable::parse((string) ($response->json('created_at') ?? now()->toIso8601String())),
        );
    }

    /**
     * Keyed by the outbound message the job sends, so two identical replies
     * stay two statuses while a resend of the same one is never posted twice.
     */
    private static function idempotencyKey(string $fallback): string
    {
        return hash('sha256', app(DeliveryAttempt::class)->messageId() ?? $fallback);
    }

    /**
     * A private mention reaches only the accounts it mentions, so the
     * participant's handle leads the text unless the user already wrote it.
     */
    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        $handle = ltrim((string) $conversation->participant_username, '@');

        if ($handle === '') {
            return $text;
        }

        $mentioned = preg_match('/(?<![\w@])@'.preg_quote($handle, '/').'(?![\w@-]|\.\w)/iu', $text) === 1;

        return $mentioned ? $text : "@{$handle} {$text}";
    }

    public function directMessageLimit(SocialAccount $account): MessageLimit
    {
        return new MessageLimit($account->maxContentLength(), ReplyLengthUnit::Characters);
    }

    public function hasReplyWindow(): bool
    {
        return false;
    }

    public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
    {
        return null;
    }

    public function maxReplyLength(SocialAccount $account): int
    {
        return $account->maxContentLength();
    }

    public function replyLengthUnit(): ReplyLengthUnit
    {
        return ReplyLengthUnit::Characters;
    }

    public function prefillsMention(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function feed(SocialAccount $account, string $url, array $query, ?string $newestRead, CarbonImmutable $since): MastodonFeedPage
    {
        if (blank($newestRead)) {
            return $this->feedSince($account, $url, $query, $since);
        }

        return $this->feedAfter($account, $url, $query, $newestRead);
    }

    /**
     * Pages forward from the newest id read with min_id: each page is the one
     * right after min_id, so the newest id read is on the last page.
     *
     * @see https://docs.joinmastodon.org/api/guidelines/#pagination
     *
     * @param  array<string, mixed>  $query
     */
    private function feedAfter(SocialAccount $account, string $url, array $query, string $minId): MastodonFeedPage
    {
        $items = collect();
        $newest = $minId;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $page = collect((array) $this->get($account, $url, [...$query, 'min_id' => $newest]));

            if ($page->isEmpty()) {
                break;
            }

            $items = $items->concat($page);
            $newest = (string) data_get($page->first(), 'id');

            if ($page->count() < (int) data_get($query, 'limit')) {
                break;
            }
        }

        return new MastodonFeedPage($items->values(), $newest);
    }

    /**
     * Pages back to $since with max_id, on a feed never read before.
     *
     * @param  array<string, mixed>  $query
     */
    private function feedSince(SocialAccount $account, string $url, array $query, CarbonImmutable $since): MastodonFeedPage
    {
        $items = collect();
        $newest = null;
        $maxId = null;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $page = collect((array) $this->get($account, $url, [...$query, 'max_id' => $maxId]));

            if ($page->isEmpty()) {
                break;
            }

            $newest ??= (string) data_get($page->first(), 'id');
            $fresh = $page->filter(fn (array $item): bool => CarbonImmutable::parse((string) data_get($item, 'created_at'))->gte($since));
            $items = $items->concat($fresh);
            $maxId = (string) data_get($page->last(), 'id');

            if ($fresh->count() < $page->count() || $page->count() < (int) data_get($query, 'limit')) {
                break;
            }
        }

        return new MastodonFeedPage($items->values(), $newest);
    }

    /** @return array<string, mixed> */
    private function context(SocialAccount $account, string $instance, string $statusId): array
    {
        return (array) $this->get($account, "{$instance}/api/v1/statuses/{$statusId}/context", []);
    }

    /**
     * The `types[]` key is sent as written (types%5B%5D=mention), the form Rails reads as an array.
     *
     * @param  array<string, mixed>  $query
     * @return array<int|string, mixed>
     */
    private function get(SocialAccount $account, string $url, array $query): array
    {
        $response = $this->socialHttp()->withToken($account->access_token)
            ->get($url, Arr::where($query, fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw MastodonPublishException::fromApiResponse($response);
        }

        return (array) $response->json();
    }

    /** @param array<string, mixed> $root */
    private function subject(array $root): IncomingSubject
    {
        return new IncomingSubject(
            platformId: (string) data_get($root, 'id'),
            text: $this->plainText((string) data_get($root, 'content')),
            media: $this->media((array) data_get($root, 'media_attachments', [])),
            url: data_get($root, 'url') ?? data_get($root, 'uri'),
            publishedAt: CarbonImmutable::parse((string) data_get($root, 'created_at')),
            remoteId: (string) data_get($root, 'id'),
        );
    }

    /** @param array<string, mixed> $status */
    private function commentToMessage(SocialAccount $account, array $status, IncomingSubject $subject, string $rootId): IncomingMessage
    {
        $parentId = (string) data_get($status, 'in_reply_to_id');
        $accountId = (string) data_get($status, 'account.id');

        return new IncomingMessage(
            kind: ConversationKind::Comment,
            subject: $subject,
            platformMessageId: (string) data_get($status, 'id'),
            platformParentId: $parentId === $rootId ? null : $parentId,
            direction: MessageDirection::fromAuthor($accountId, $account),
            authorPlatformId: $accountId,
            authorName: data_get($status, 'account.display_name') ?: data_get($status, 'account.username'),
            authorUsername: data_get($status, 'account.acct'),
            authorAvatarUrl: data_get($status, 'account.avatar'),
            body: $this->plainText((string) data_get($status, 'content')),
            media: $this->media((array) data_get($status, 'media_attachments', [])),
            platformUrl: data_get($status, 'url') ?? data_get($status, 'uri'),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($status, 'created_at')),
            meta: Arr::where([
                'visibility' => data_get($status, 'visibility'),
                'spoiler_text' => data_get($status, 'spoiler_text'),
            ], fn (mixed $value): bool => filled($value)),
        );
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return list<array{type: string, url: string, thumbnail_url?: string|null}>
     */
    private function media(array $attachments): array
    {
        return collect($attachments)
            ->filter(fn (mixed $attachment): bool => collect(self::MEDIA_ATTACHMENT_TYPES)->containsStrict(data_get($attachment, 'type')))
            ->map(fn (array $attachment): array => [
                'type' => self::mediaType((string) data_get($attachment, 'type'))->value,
                'url' => (string) data_get($attachment, 'url'),
                'thumbnail_url' => data_get($attachment, 'preview_url'),
            ])
            ->values()
            ->all();
    }

    private function plainText(string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/p>\s*<p>/i'], ["\n", "\n\n"], $html) ?? $html;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
    }

    /** @param  list<IncomingMessage>  $messages */
    private static function syncRead(array $messages, string $cursor, ?CarbonInterface $retryAt): InboxSyncRead
    {
        if (filled($retryAt)) {
            return InboxSyncRead::waitUntil($messages, $cursor, $retryAt);
        }

        return InboxSyncRead::caughtUp($messages, $cursor);
    }

    private static function stopsUntil(Throwable $exception): CarbonInterface
    {
        if (! $exception instanceof MastodonPublishException || ! $exception->isLimit()) {
            return now()->addMinutes(self::TRANSIENT_RETRY_MINUTES);
        }

        return $exception->retryAt ?? now()->addMinutes(self::RATE_LIMIT_WINDOW_MINUTES);
    }

    /**
     * The replies a poll stopped before, kept for the next one.
     *
     * @param  Collection<int, string>  $candidates
     * @param  array<string, true>  $handled
     * @return list<string>
     */
    private static function backlog(Collection $candidates, int $stoppedAt, array $handled): array
    {
        return $candidates->slice($stoppedAt)
            ->reject(fn (string $id): bool => Arr::has($handled, $id))
            ->take(self::MAX_BACKLOG)
            ->values()
            ->all();
    }

    /**
     * Mastodon's own attachment types: a GIF arrives as a looping `gifv` video.
     */
    private static function mediaType(string $attachmentType): MediaType
    {
        if ($attachmentType === 'image') {
            return MediaType::Image;
        }

        return MediaType::Video;
    }
}
