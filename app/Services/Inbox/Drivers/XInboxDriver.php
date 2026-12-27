<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Enums\X\ProblemType;
use App\Exceptions\Inbox\DeliveryUnconfirmedException;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Inbox\ReplyNotAllowedException;
use App\Exceptions\Inbox\XInboxReadFailedException;
use App\Exceptions\Inbox\XInboxReadSkippedException;
use App\Exceptions\Social\XPublishException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\InboxHttpClient;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\SendsWithSocialTimeout;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxReads;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxWrites;
use App\Services\Inbox\Drivers\X\XConversationRoots;
use App\Services\Inbox\Drivers\X\XDirectMessageMapper;
use App\Services\Inbox\Drivers\X\XIncludes;
use App\Services\Inbox\Drivers\X\XMentionMapper;
use App\Services\Inbox\Drivers\X\XReadFloor;
use App\Services\Inbox\InboxDrivers;
use App\Support\Social\XResponseIds;
use App\Support\Wallet\XPublishCost;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Throwable;

class XInboxDriver implements DirectMessageDriver, InboxDriver, PaysPerRequest, SendsWithSocialTimeout
{
    use ChargesXInboxReads, ChargesXInboxWrites, InboxHttpClient;

    public const int PAGE_SIZE = 100;

    /** X serves at most the 800 latest mentions; a direct message read stops there too. */
    private const int MAX_PAGES = 8;

    private const array MENTION_KINDS = [ConversationKind::Comment, ConversationKind::Mention];

    private const int DIRECT_MESSAGE_PROBE_SIZE = 1;

    private const int DIRECT_MESSAGE_FIRST_PAGE_SIZE = 10;

    private const int MAX_DIRECT_MESSAGE_LENGTH = 10_000;

    private const int RATE_LIMIT_WINDOW_MINUTES = 15;

    private const string TWEET_FIELDS = 'created_at,conversation_id,in_reply_to_user_id,referenced_tweets,author_id,entities,attachments';

    private const string USER_FIELDS = 'name,username,profile_image_url';

    private const string MEDIA_FIELDS = 'url,preview_image_url,type';

    public function __construct(private XConversationRoots $roots) {}

    /** @return list<ConversationKind> */
    public function conversationKinds(): array
    {
        return [...self::MENTION_KINDS, ConversationKind::DirectMessage];
    }

    public static function readOperation(ConversationKind $kind): Operation
    {
        return match ($kind) {
            ConversationKind::Comment, ConversationKind::Mention => Operation::XPostRead,
            ConversationKind::DirectMessage => Operation::XDmEventRead,
        };
    }

    /**
     * The smallest read a poll of this kind pays for before it can take in
     * anything new: the mentions page, or the newest direct message event and
     * the small first page behind it.
     */
    public static function pollReadQuantity(ConversationKind $kind): int
    {
        return match ($kind) {
            ConversationKind::Comment, ConversationKind::Mention => self::PAGE_SIZE,
            ConversationKind::DirectMessage => self::DIRECT_MESSAGE_PROBE_SIZE + self::DIRECT_MESSAGE_FIRST_PAGE_SIZE,
        };
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        if ($kind === ConversationKind::DirectMessage) {
            return $this->firstPageOrStopped($account, $kind, $cursor, fn (): InboxSyncRead => $this->readDirectMessages($account, $cursor, $since));
        }

        $kinds = collect(app(InboxDrivers::class)->enabledKinds($account));

        if (! $this->readsMentions($kinds, $kind)) {
            return new InboxSyncRead([], $cursor);
        }

        $cursor = $this->sharedCursor($account, $kind, $cursor);

        return $this->firstPageOrStopped($account, $kind, $cursor, fn (): InboxSyncRead => $this->pollMentions($account, $kind, $kinds, $cursor, $since));
    }

    /**
     * @throws ReplyNotAllowedException
     * @throws DeliveryUnconfirmedException
     */
    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
    {
        $hash = sha1($text);

        try {
            $id = $this->chargedInboxWrite(
                $account,
                XPublishCost::segmentOperation($text),
                $parent,
                "x-inbox-reply:{$parent->id}:{$hash}",
                fn (): Response => $this->post($account, '/tweets', ['text' => $text, 'reply' => ['in_reply_to_tweet_id' => $parent->platform_message_id]]),
                fn (Response $response): ?string => XResponseIds::at($response, 'data.id'),
            );
        } catch (XPublishException $exception) {
            if ($exception->platformErrorCode === ProblemType::NotAuthorizedForResource->value) {
                throw new ReplyNotAllowedException('X only takes API replies to posts that mention the account or are in its threads.', previous: $exception);
            }

            throw $exception;
        }

        return new SentMessage(
            platformMessageId: $id,
            platformUrl: XMentionMapper::statusUrl((string) $account->username, $id),
            platformCreatedAt: now(),
        );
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
        return false;
    }

    /**
     * @throws DeliveryUnconfirmedException
     */
    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage
    {
        $participantId = $this->participantId($account, $conversation);
        $hash = sha1($text);

        $id = $this->chargedInboxWrite(
            $account,
            Operation::XDmCreate,
            $conversation,
            "x-inbox-dm:{$conversation->id}:{$hash}",
            fn (): Response => $this->post($account, "/dm_conversations/with/{$participantId}/messages", ['text' => $text]),
            fn (Response $response): ?string => XResponseIds::at($response, 'data.dm_event_id'),
        );

        return new SentMessage(
            platformMessageId: $id,
            platformUrl: null,
            platformCreatedAt: now(),
        );
    }

    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        return $text;
    }

    public function directMessageLimit(SocialAccount $account): MessageLimit
    {
        return new MessageLimit(self::MAX_DIRECT_MESSAGE_LENGTH, ReplyLengthUnit::Characters);
    }

    public function hasReplyWindow(): bool
    {
        return false;
    }

    public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
    {
        return null;
    }

    /**
     * A page that fails after others were read keeps them and the cursor where
     * it was, since the unread pages are older: the balance waits for funds,
     * the owner's switch only keeps what was read, a limit waits for its reset
     * and anything else is recorded as a failure, still waiting for funds when
     * a root read could not be paid for.
     *
     * @param  list<IncomingMessage>  $messages
     */
    private function stoppedPoll(SocialAccount $account, ConversationKind $kind, ?string $cursor, array $messages, Throwable $stopped, bool $rootsUnfunded = false): InboxSyncRead
    {
        if ($stopped instanceof XInboxReadSkippedException && ! $stopped->isForBalance) {
            return new InboxSyncRead($messages, $cursor);
        }

        if ($stopped instanceof XInboxReadSkippedException) {
            return new InboxSyncRead($messages, $cursor, retryAt: now()->addMinutes(SyncInboxAccount::pollMinutes($account, $kind)), isUnfunded: true);
        }

        if ($stopped instanceof XInboxReadFailedException && $stopped->isLimit()) {
            return new InboxSyncRead($messages, $cursor, retryAt: $this->limitLiftsAt($stopped));
        }

        return new InboxSyncRead($messages, $cursor, isUnfunded: $rootsUnfunded, failure: $stopped);
    }

    /**
     * Reads page after page, each charged on its own, until X has no next page,
     * `$readsNext` says to stop or MAX_PAGES. The first page failing fails the
     * read; a later page failing stops it and hands back the pages already
     * read and paid for with what stopped it.
     *
     * @param  Closure(int, ?string): Response  $readPage
     * @param  (Closure(Response): bool)|null  $readsNext
     * @return array{0: list<Response>, 1: Throwable|null}
     */
    private function readPages(Closure $readPage, ?Closure $readsNext = null): array
    {
        $responses = [];
        $paginationToken = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $response = $readPage($page, $paginationToken);
            } catch (Throwable $exception) {
                if (blank($responses)) {
                    throw $exception;
                }

                return [$responses, $exception];
            }

            $responses[] = $response;
            $paginationToken = $response->json('meta.next_token');

            if (blank($paginationToken)) {
                break;
            }

            if (filled($readsNext) && ! $readsNext($response)) {
                break;
            }
        }

        return [$responses, null];
    }

    /**
     * The first page stopped by the balance, the owner's switch or a limit
     * reads nothing and comes back like a later page would; any other failure
     * fails the poll.
     *
     * @param  Closure(): InboxSyncRead  $read
     *
     * @throws XInboxReadFailedException
     */
    private function firstPageOrStopped(SocialAccount $account, ConversationKind $kind, ?string $cursor, Closure $read): InboxSyncRead
    {
        try {
            return $read();
        } catch (XInboxReadSkippedException|XInboxReadFailedException $stopped) {
            if ($stopped instanceof XInboxReadFailedException && ! $stopped->isLimit()) {
                throw $stopped;
            }

            return $this->stoppedPoll($account, $kind, $cursor, [], $stopped);
        }
    }

    private function limitLiftsAt(XInboxReadFailedException $exception): CarbonInterface
    {
        return $exception->retryAt ?? now()->addMinutes(self::RATE_LIMIT_WINDOW_MINUTES);
    }

    /**
     * The newest event alone is read first, so a quiet inbox costs one event
     * a day (X bills an event once per UTC day); only when it is new are the
     * pages read back to the cursor, or to the lower bound on the first read.
     * X bills every event a page returns, new or not, so the first page is
     * small and full pages follow only while every event read is new.
     *
     * @throws XInboxReadSkippedException
     * @throws XInboxReadFailedException
     */
    private function readDirectMessages(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $newest = (array) $this->directMessageEvents($account, self::DIRECT_MESSAGE_PROBE_SIZE, null)->json('data.0', []);
        $newestId = data_get($newest, 'id');
        $stopAt = $this->readsSince($account, $since);

        if (blank($newestId) || (string) $newestId === $cursor) {
            return new InboxSyncRead([], $cursor);
        }

        if (! $this->isNewDirectMessage($newest, $cursor, $stopAt)) {
            return new InboxSyncRead([], $this->laterId($cursor, (string) $newestId));
        }

        $isNew = fn (array $event): bool => $this->isNewDirectMessage($event, $cursor, $stopAt);

        [$responses, $stopped] = $this->readPages(
            fn (int $page, ?string $paginationToken): Response => $this->directMessageEvents($account, $this->directMessagePageSize($page), $paginationToken),
            fn (Response $response): bool => $response->collect('data')->every($isNew),
        );

        $mapper = XDirectMessageMapper::fromResponses($account, $responses);
        $messages = collect($responses)
            ->flatMap(fn (Response $response): array => (array) $response->json('data', []))
            ->takeWhile($isNew)
            ->filter(fn (array $event): bool => $mapper->isOneToOne($event))
            ->map(fn (array $event): IncomingMessage => $mapper->message($event))
            ->values()
            ->all();

        if (filled($stopped)) {
            return $this->stoppedPoll($account, ConversationKind::DirectMessage, $cursor, $messages, $stopped);
        }

        return new InboxSyncRead($messages, (string) $newestId);
    }

    private function laterId(?string $cursor, string $id): string
    {
        if (filled($cursor) && (int) $cursor > (int) $id) {
            return $cursor;
        }

        return $id;
    }

    private function directMessagePageSize(int $page): int
    {
        if ($page === 0) {
            return self::DIRECT_MESSAGE_FIRST_PAGE_SIZE;
        }

        return self::PAGE_SIZE;
    }

    /**
     * New means newer than the cursor and never older than the read's floor,
     * so a cursor left from a long gap does not buy history before it.
     *
     * @param  array<string, mixed>  $event
     */
    private function isNewDirectMessage(array $event, ?string $cursor, CarbonImmutable $stopAt): bool
    {
        if (XReadFloor::isOlderThan($event, $stopAt)) {
            return false;
        }

        if (blank($cursor)) {
            return true;
        }

        return (int) data_get($event, 'id') > (int) $cursor;
    }

    private function readsSince(SocialAccount $account, CarbonImmutable $since): CarbonImmutable
    {
        if (! $account->billsXReads()) {
            return $since;
        }

        $enabledAt = $account->x_inbox_enabled_at;

        if (blank($enabledAt)) {
            return $since;
        }

        if ($enabledAt->lte($since)) {
            return $since;
        }

        return $enabledAt->toImmutable();
    }

    /**
     * X answers 403 to a direct message read the app or the account may not
     * make: a known state the inbox shows, never a failure to report.
     *
     * @throws XInboxReadSkippedException
     * @throws XInboxReadFailedException
     */
    private function directMessageEvents(SocialAccount $account, int $maxResults, ?string $paginationToken): Response
    {
        try {
            return $this->chargedInboxRead(
                $account,
                Operation::XDmEventRead,
                XBilledResourceType::DmEvent,
                $maxResults,
                fn (): Response => $this->get($account, '/dm_events', [
                    'max_results' => $maxResults,
                    'pagination_token' => $paginationToken,
                    'event_types' => 'MessageCreate',
                    'dm_event.fields' => 'created_at,dm_conversation_id,sender_id,participant_ids,attachments,text',
                    'expansions' => 'sender_id,participant_ids,attachments.media_keys',
                    'user.fields' => self::USER_FIELDS,
                    'media.fields' => self::MEDIA_FIELDS,
                ]),
            );
        } catch (XInboxReadFailedException $exception) {
            if ($exception->isForbidden()) {
                throw new DirectMessagesUnavailableException('X refuses direct message reads for this channel.', previous: $exception);
            }

            throw $exception;
        }
    }

    /** @param Collection<int, ConversationKind> $kinds */
    private function readsMentions(Collection $kinds, ConversationKind $kind): bool
    {
        $reader = $kinds->first(fn (ConversationKind $synced): bool => collect(self::MENTION_KINDS)->contains($synced));

        return $reader === $kind;
    }

    /**
     * Comments and mentions share one read, so the kind that reads now starts
     * where the other one stopped when it read last.
     */
    private function sharedCursor(SocialAccount $account, ConversationKind $kind, ?string $cursor): ?string
    {
        return InboxSyncState::query()
            ->where('social_account_id', $account->id)
            ->whereIn('kind', self::MENTION_KINDS)
            ->where('kind', '!=', $kind)
            ->pluck('cursor')
            ->push($cursor)
            ->filter(fn (?string $stored): bool => filled($stored))
            ->sortByDesc(fn (string $stored): int => (int) $stored)
            ->first();
    }

    /**
     * X lists mentions newest first, so pages a poll could not read are older
     * than every post read: the cursor stays where it was and the next poll
     * reads again from it (the posts already paid for that UTC day are
     * refunded). X may ignore `start_time` next to `since_id`, so a post older
     * than the floor is dropped and stops the read.
     *
     * @param  Collection<int, ConversationKind>  $kinds
     *
     * @throws XInboxReadSkippedException
     * @throws XInboxReadFailedException
     */
    private function pollMentions(SocialAccount $account, ConversationKind $kind, Collection $kinds, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $stopAt = $this->readsSince($account, $since);

        [$responses, $stopped] = $this->readPages(
            fn (int $page, ?string $paginationToken): Response => $this->mentionsPage($account, $cursor, $stopAt, $paginationToken),
            fn (Response $response): bool => $response->collect('data')->doesntContain(fn (array $tweet): bool => XReadFloor::isOlderThan($tweet, $stopAt)),
        );

        $mapper = XMentionMapper::fromResponses($account, $responses, $stopAt);
        $roots = $this->classifyRoots($account, $mapper, $kinds);
        $heldBack = $this->heldBackReplies($mapper->tweets, $roots['unread']);
        $messages = $this->messages($mapper, $mapper->tweets->diffKeys($heldBack), $roots, $kinds);
        $stopped ??= $roots['failure'];

        if (filled($stopped)) {
            return $this->stoppedPoll($account, $kind, $cursor, $messages, $stopped, $roots['unfunded']);
        }

        return new InboxSyncRead($messages, $this->nextCursor(Arr::first($responses), $cursor, $heldBack), isUnfunded: $roots['unfunded']);
    }

    /**
     * @throws XInboxReadSkippedException
     * @throws XInboxReadFailedException
     */
    private function mentionsPage(SocialAccount $account, ?string $cursor, CarbonImmutable $stopAt, ?string $paginationToken): Response
    {
        return $this->chargedInboxRead(
            $account,
            Operation::XPostRead,
            XBilledResourceType::Post,
            self::PAGE_SIZE,
            fn (): Response => $this->get($account, "/users/{$account->platform_user_id}/mentions", [
                'since_id' => $cursor,
                'start_time' => $stopAt->utc()->toIso8601ZuluString(),
                'max_results' => self::PAGE_SIZE,
                'pagination_token' => $paginationToken,
                'tweet.fields' => self::TWEET_FIELDS,
                'expansions' => 'author_id,attachments.media_keys',
                'user.fields' => self::USER_FIELDS,
                'media.fields' => self::MEDIA_FIELDS,
            ]),
        );
    }

    /**
     * Replies whose root could not be read for now.
     *
     * @param  Collection<int, array<string, mixed>>  $tweets
     * @param  Collection<int, string>  $unreadRoots
     * @return Collection<int, array<string, mixed>>
     */
    private function heldBackReplies(Collection $tweets, Collection $unreadRoots): Collection
    {
        return $tweets
            ->reject(fn (array $tweet): bool => XMentionMapper::isRoot($tweet))
            ->filter(fn (array $tweet): bool => $unreadRoots->contains(XMentionMapper::conversationId($tweet)));
    }

    /**
     * A reply whose root could not be read for now is left out, and the
     * cursor stays just below the oldest of them, so the next poll reads it
     * again (the posts already paid for that UTC day are refunded).
     *
     * @param  Collection<int, array<string, mixed>>  $heldBack
     */
    private function nextCursor(Response $firstPage, ?string $cursor, Collection $heldBack): ?string
    {
        if ($heldBack->isNotEmpty()) {
            return (string) ($heldBack->min(fn (array $tweet): int => (int) data_get($tweet, 'id')) - 1);
        }

        $newestId = $firstPage->json('meta.newest_id');

        if (blank($newestId)) {
            return $cursor;
        }

        return (string) $newestId;
    }

    /**
     * A root X refuses for good (deleted, protected) is remembered as not the
     * channel's, so its replies are filed as mentions; a root that could not
     * be read for now (no balance, a limit, a server error, a refusal of the
     * account rather than of the post) is left unread. With comments off no
     * root is looked up: a reply on X mentions the channel, so every reply is
     * filed as a mention. A dead token stops the root reads: the roots left
     * are unread and the expiry is handed back with the posts already paid for.
     *
     * @param  Collection<int, ConversationKind>  $kinds
     * @return array{known: array<string, bool>, publications: array<string, DiscoveredPublication|null>, unread: Collection<int, string>, unfunded: bool, failure: TokenExpiredException|null}
     */
    private function classifyRoots(SocialAccount $account, XMentionMapper $mapper, Collection $kinds): array
    {
        $roots = ['known' => [], 'publications' => [], 'unread' => collect(), 'unfunded' => false, 'failure' => null];

        if (! $kinds->contains(ConversationKind::Comment)) {
            return $roots;
        }

        $replies = $mapper->tweets->reject(fn (array $tweet): bool => XMentionMapper::isRoot($tweet));
        $roots['known'] = $this->roots->known($account, $replies->map(XMentionMapper::conversationId(...))->values()->all());

        foreach ($this->unknownChannelRoots($account, $replies, $roots['known']) as $conversationId) {
            if (filled($roots['failure'])) {
                $roots['unread']->push($conversationId);

                continue;
            }

            try {
                $publication = $this->channelRoot($account, $mapper, $conversationId);
            } catch (TokenExpiredException $expired) {
                $roots['unread']->push($conversationId);
                $roots['failure'] = $expired;

                continue;
            } catch (XInboxReadSkippedException|ConnectionException $unread) {
                $roots['unread']->push($conversationId);

                if ($unread instanceof XInboxReadSkippedException && $unread->isForBalance) {
                    $roots['unfunded'] = true;
                }

                continue;
            } catch (XInboxReadFailedException $exception) {
                if (! $exception->refusesResource()) {
                    $roots['unread']->push($conversationId);

                    continue;
                }

                $publication = null;
            }

            $roots['known'][$conversationId] = filled($publication);
            $roots['publications'][$conversationId] = $publication;
            $this->roots->remember($account, $conversationId, $roots['known'][$conversationId]);
        }

        return $roots;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $replies
     * @param  array<string, bool>  $known
     * @return Collection<int, string>
     */
    private function unknownChannelRoots(SocialAccount $account, Collection $replies, array $known): Collection
    {
        return $replies
            ->filter(fn (array $tweet): bool => (string) data_get($tweet, 'in_reply_to_user_id') === $account->platform_user_id)
            ->map(XMentionMapper::conversationId(...))
            ->reject(fn (string $conversationId): bool => Arr::exists($known, $conversationId))
            ->unique()
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $tweets
     * @param  array{known: array<string, bool>, publications: array<string, DiscoveredPublication|null>}  $roots
     * @param  Collection<int, ConversationKind>  $kinds
     * @return list<IncomingMessage>
     */
    private function messages(XMentionMapper $mapper, Collection $tweets, array $roots, Collection $kinds): array
    {
        return $tweets
            ->map(function (array $tweet) use ($mapper, $roots): IncomingMessage {
                $conversationId = XMentionMapper::conversationId($tweet);

                if (! XMentionMapper::isRoot($tweet) && data_get($roots['known'], $conversationId) === true) {
                    return $mapper->comment($tweet, data_get($roots['publications'], $conversationId));
                }

                return $mapper->mention($tweet);
            })
            ->filter(fn (IncomingMessage $message): bool => $kinds->contains($message->kind))
            ->values()
            ->all();
    }

    /**
     * @throws XInboxReadSkippedException
     * @throws XInboxReadFailedException
     * @throws TokenExpiredException
     */
    private function channelRoot(SocialAccount $account, XMentionMapper $mapper, string $conversationId): ?DiscoveredPublication
    {
        $response = $this->chargedInboxRead(
            $account,
            Operation::XPostRead,
            XBilledResourceType::Post,
            1,
            fn (): Response => $this->get($account, "/tweets/{$conversationId}", [
                'tweet.fields' => 'created_at,author_id,attachments',
                'expansions' => 'attachments.media_keys',
                'media.fields' => self::MEDIA_FIELDS,
            ]),
        );

        $root = (array) $response->json('data', []);

        if ((string) data_get($root, 'author_id') !== $account->platform_user_id) {
            return null;
        }

        return $mapper->publication($root, XIncludes::media([$response]));
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws XInboxReadFailedException
     */
    private function get(SocialAccount $account, string $path, array $query): Response
    {
        $response = $this->socialHttp()
            ->withToken($account->access_token)
            ->get(config('trypost.platforms.x.api').$path, Arr::where($query, fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw XInboxReadFailedException::fromApiResponse($response);
        }

        return $response;
    }

    /** @param array<string, mixed> $body */
    private function post(SocialAccount $account, string $path, array $body): Response
    {
        return $this->socialHttp()
            ->withToken($account->access_token)
            ->post(config('trypost.platforms.x.api').$path, $body);
    }

    private function participantId(SocialAccount $account, InboxConversation $conversation): string
    {
        $participantId = XDirectMessageMapper::otherParticipant((string) $conversation->platform_conversation_id, (string) $account->platform_user_id);

        if (blank($participantId)) {
            throw new DirectMessagesUnavailableException('The X conversation names no other participant.');
        }

        return $participantId;
    }
}
