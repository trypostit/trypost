<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\PollResult;
use App\Dto\Inbox\SentReply;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Wallet\Operation;
use App\Enums\X\ProblemType;
use App\Exceptions\Inbox\DeliveryUnconfirmedException;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Inbox\ReplyNotAllowedException;
use App\Exceptions\Inbox\XInboxReadFailed;
use App\Exceptions\Inbox\XInboxReadSkipped;
use App\Exceptions\Social\XPublishException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\InboxHttpClient;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxReads;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxWrites;
use App\Services\Inbox\Drivers\X\XConversationRoots;
use App\Services\Inbox\Drivers\X\XDirectMessageMapper;
use App\Services\Inbox\Drivers\X\XMentionMapper;
use App\Services\Inbox\InboxDrivers;
use App\Support\Wallet\XBilledResources;
use App\Support\Wallet\XPublishCost;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class XInboxDriver implements DirectMessageDriver, InboxDriver
{
    use ChargesXInboxReads, ChargesXInboxWrites, InboxHttpClient;

    public const int PAGE_SIZE = 100;

    /** X serves at most the 800 latest mentions; a DM read stops there too. */
    private const int MAX_PAGES = 8;

    private const array MENTION_KINDS = [ConversationKind::Comment, ConversationKind::Mention];

    private const int DM_PROBE_SIZE = 1;

    private const int DM_FIRST_PAGE_SIZE = 10;

    private const int DM_MAX_LENGTH = 10_000;

    private const int RATE_LIMIT_WINDOW_MINUTES = 15;

    private const string TWEET_FIELDS = 'created_at,conversation_id,in_reply_to_user_id,referenced_tweets,author_id,entities,attachments';

    public function __construct(private XConversationRoots $roots) {}

    /** @return list<ConversationKind> */
    public function kinds(): array
    {
        return [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage];
    }

    public static function readOperation(ConversationKind $kind): Operation
    {
        return match ($kind) {
            ConversationKind::Comment, ConversationKind::Mention => Operation::XPostRead,
            ConversationKind::DirectMessage => Operation::XDmEventRead,
        };
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): PollResult
    {
        if ($kind === ConversationKind::DirectMessage) {
            return $this->pollDirectMessages($account, $cursor, $since);
        }

        if (! $this->readsMentions($account, $kind)) {
            return new PollResult([], $cursor);
        }

        $cursor = $this->sharedCursor($account, $kind, $cursor);

        try {
            return $this->pollMentions($account, $kind, $cursor, $since);
        } catch (XInboxReadSkipped) {
            return $this->skippedPoll($account, $kind, $cursor);
        }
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
            ConversationKind::DirectMessage => self::DM_PROBE_SIZE + self::DM_FIRST_PAGE_SIZE,
        };
    }

    /**
     * @param  list<IncomingMessage>  $messages
     */
    private function skippedPoll(SocialAccount $account, ConversationKind $kind, ?string $cursor, array $messages = []): PollResult
    {
        return new PollResult($messages, $cursor, retryAt: now()->addMinutes(SyncInboxAccount::pollMinutes($account, $kind)), unfunded: true);
    }

    private function pollDirectMessages(SocialAccount $account, ?string $cursor, CarbonImmutable $since): PollResult
    {
        try {
            return $this->readDirectMessages($account, $cursor, $since);
        } catch (XInboxReadSkipped) {
            return $this->skippedPoll($account, ConversationKind::DirectMessage, $cursor);
        } catch (XInboxReadFailed $exception) {
            if (! $exception->isLimit()) {
                throw $exception;
            }

            return new PollResult([], $cursor, retryAt: $this->limitLiftsAt($exception));
        }
    }

    private function limitLiftsAt(XInboxReadFailed $exception): CarbonInterface
    {
        return $exception->retryAt ?? now()->addMinutes(self::RATE_LIMIT_WINDOW_MINUTES);
    }

    /**
     * The newest event alone is read first, so a quiet inbox costs one event
     * a day (X bills an event once per UTC day); only when it is new are the
     * pages read back to the cursor, or to the lower bound on the first read.
     * X bills every event a page returns, new or not, so the first page is
     * small and full pages follow only while every event read is new. A page
     * the balance or a limit stops keeps the events already read and the
     * cursor where it was, so the next poll reaches the unread ones.
     *
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function readDirectMessages(SocialAccount $account, ?string $cursor, CarbonImmutable $since): PollResult
    {
        $newest = (array) $this->dmEvents($account, self::DM_PROBE_SIZE, null)->json('data.0', []);
        $newestId = data_get($newest, 'id');
        $stopAt = $this->dmLowerBound($account, $since);

        if (blank($newestId) || (string) $newestId === $cursor) {
            return new PollResult([], $cursor);
        }

        if (! $this->isNewDirectMessage($newest, $cursor, $stopAt)) {
            return new PollResult([], $this->laterId($cursor, (string) $newestId));
        }

        $responses = [];
        $events = collect();
        $paginationToken = null;
        $stopped = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $response = $this->dmEvents($account, $this->dmPageSize($page), $paginationToken);
            } catch (XInboxReadSkipped|XInboxReadFailed $exception) {
                $stopped = $this->stoppedAfterFirstPage($exception, $responses);

                break;
            }

            $responses[] = $response;
            $read = $response->collect('data');
            $fresh = $read->takeWhile(fn (array $event): bool => $this->isNewDirectMessage($event, $cursor, $stopAt));
            $events = $events->concat($fresh);
            $paginationToken = $response->json('meta.next_token');

            if ($fresh->count() < $read->count() || blank($paginationToken)) {
                break;
            }
        }

        $mapper = XDirectMessageMapper::fromResponses($account, $responses);
        $messages = $events
            ->filter(fn (array $event): bool => $mapper->isOneToOne($event))
            ->map(fn (array $event): IncomingMessage => $mapper->message($event))
            ->values()
            ->all();

        if (filled($stopped)) {
            return $this->stoppedPoll($account, ConversationKind::DirectMessage, $cursor, $messages, $stopped);
        }

        return new PollResult($messages, (string) $newestId);
    }

    /**
     * A page the balance or a limit stops after pages were already read keeps
     * those pages; on the first page it stops the poll as before.
     *
     * @param  list<Response>  $responses
     *
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function stoppedAfterFirstPage(XInboxReadSkipped|XInboxReadFailed $exception, array $responses): XInboxReadSkipped|XInboxReadFailed
    {
        if (blank($responses)) {
            throw $exception;
        }

        if ($exception instanceof XInboxReadFailed && ! $exception->isLimit()) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * @param  list<IncomingMessage>  $messages
     */
    private function stoppedPoll(SocialAccount $account, ConversationKind $kind, ?string $cursor, array $messages, XInboxReadSkipped|XInboxReadFailed $stopped): PollResult
    {
        if ($stopped instanceof XInboxReadSkipped) {
            return $this->skippedPoll($account, $kind, $cursor, $messages);
        }

        return new PollResult($messages, $cursor, retryAt: $this->limitLiftsAt($stopped));
    }

    private function laterId(?string $cursor, string $id): string
    {
        if (filled($cursor) && (int) $cursor > (int) $id) {
            return $cursor;
        }

        return $id;
    }

    private function dmPageSize(int $page): int
    {
        if ($page === 0) {
            return self::DM_FIRST_PAGE_SIZE;
        }

        return self::PAGE_SIZE;
    }

    /** @param array<string, mixed> $event */
    private function isNewDirectMessage(array $event, ?string $cursor, CarbonImmutable $stopAt): bool
    {
        if (filled($cursor)) {
            return (int) data_get($event, 'id') > (int) $cursor;
        }

        return CarbonImmutable::parse((string) data_get($event, 'created_at'))->gte($stopAt);
    }

    private function dmLowerBound(SocialAccount $account, CarbonImmutable $since): CarbonImmutable
    {
        $enabledAt = $account->billsXReads() ? $account->x_inbox_enabled_at : null;

        if (filled($enabledAt) && $enabledAt->gt($since)) {
            return $enabledAt->toImmutable();
        }

        return $since;
    }

    /**
     * X answers 403 to a direct message read the app or the account may not
     * make: a known state the inbox shows, never a failure to report.
     *
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function dmEvents(SocialAccount $account, int $maxResults, ?string $paginationToken): Response
    {
        try {
            return $this->chargedInboxRead(
                $account,
                Operation::XDmEventRead,
                XBilledResources::DM_EVENT,
                $maxResults,
                fn (): Response => $this->get($account, '/dm_events', [
                    'max_results' => $maxResults,
                    'pagination_token' => $paginationToken,
                    'event_types' => 'MessageCreate',
                    'dm_event.fields' => 'created_at,dm_conversation_id,sender_id,participant_ids,attachments,text',
                    'expansions' => 'sender_id,participant_ids,attachments.media_keys',
                    'user.fields' => 'name,username,profile_image_url',
                    'media.fields' => 'url,preview_image_url,type',
                ]),
                fn (Response $response): array => $response->collect('data')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
            );
        } catch (XInboxReadFailed $exception) {
            if ($exception->isForbidden()) {
                throw new DirectMessagesUnavailableException('X refuses direct message reads for this channel.', previous: $exception);
            }

            throw $exception;
        }
    }

    private function readsMentions(SocialAccount $account, ConversationKind $kind): bool
    {
        $reader = collect(app(InboxDrivers::class)->kindsFor($account))
            ->first(fn (ConversationKind $synced): bool => collect(self::MENTION_KINDS)->contains($synced));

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
     * A page the balance or a limit stops keeps the pages already read, and
     * the cursor stays where it was: X lists mentions newest first, so the
     * unread ones are older than every post read, and the next poll reads
     * again from the cursor (the posts already paid for that UTC day are
     * refunded).
     *
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function pollMentions(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): PollResult
    {
        $responses = [];
        $paginationToken = null;
        $stopped = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $response = $this->mentionsPage($account, $cursor, $since, $paginationToken);
            } catch (XInboxReadSkipped|XInboxReadFailed $exception) {
                $stopped = $this->stoppedAfterFirstPage($exception, $responses);

                break;
            }

            $responses[] = $response;
            $paginationToken = $response->json('meta.next_token');

            if (blank($paginationToken)) {
                break;
            }
        }

        $mapper = XMentionMapper::fromResponses($account, $responses);
        [$roots, $publications, $unread] = $this->classifyRoots($account, $mapper);
        $heldBack = $mapper->tweets->filter(fn (array $tweet): bool => $unread->contains((string) data_get($tweet, 'conversation_id')) && ! XMentionMapper::isRoot($tweet));
        $messages = $this->messages($account, $mapper, $mapper->tweets->diffKeys($heldBack), $roots, $publications);

        if (filled($stopped)) {
            return $this->stoppedPoll($account, $kind, $cursor, $messages, $stopped);
        }

        return new PollResult($messages, $this->nextCursor(head($responses), $cursor, $heldBack));
    }

    /**
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function mentionsPage(SocialAccount $account, ?string $cursor, CarbonImmutable $since, ?string $paginationToken): Response
    {
        return $this->chargedInboxRead(
            $account,
            Operation::XPostRead,
            XBilledResources::POST,
            self::PAGE_SIZE,
            fn (): Response => $this->get($account, "/users/{$account->platform_user_id}/mentions", [
                ...$this->lowerBound($account, $cursor, $since),
                'max_results' => self::PAGE_SIZE,
                'pagination_token' => $paginationToken,
                'exclude' => 'retweets',
                'tweet.fields' => self::TWEET_FIELDS,
                'expansions' => 'author_id,attachments.media_keys',
                'user.fields' => 'name,username,profile_image_url',
                'media.fields' => 'url,preview_image_url,type',
            ]),
            fn (Response $response): array => $response->collect('data')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
        );
    }

    /** @return array<string, string> */
    private function lowerBound(SocialAccount $account, ?string $cursor, CarbonImmutable $since): array
    {
        if (filled($cursor)) {
            return ['since_id' => $cursor];
        }

        $enabledAt = $account->billsXReads() ? $account->x_inbox_enabled_at : null;

        if (filled($enabledAt) && $enabledAt->gt($since)) {
            return ['start_time' => $enabledAt->toImmutable()->utc()->toIso8601ZuluString()];
        }

        return ['start_time' => $since->utc()->toIso8601ZuluString()];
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
     * account rather than of the post) is left unread.
     *
     * @return array{0: array<string, bool>, 1: array<string, DiscoveredPublication|null>, 2: Collection<int, string>}
     *
     * @throws XInboxReadSkipped
     */
    private function classifyRoots(SocialAccount $account, XMentionMapper $mapper): array
    {
        $replies = $mapper->tweets->reject(fn (array $tweet): bool => XMentionMapper::isRoot($tweet));
        $roots = $this->roots->known($account, $replies->map(fn (array $tweet): string => (string) data_get($tweet, 'conversation_id'))->values()->all());
        $publications = [];
        $unread = collect();

        $unknown = $replies
            ->filter(fn (array $tweet): bool => (string) data_get($tweet, 'in_reply_to_user_id') === $account->platform_user_id)
            ->map(fn (array $tweet): string => (string) data_get($tweet, 'conversation_id'))
            ->reject(fn (string $conversationId): bool => Arr::exists($roots, $conversationId))
            ->unique();

        foreach ($unknown as $conversationId) {
            try {
                $publication = $this->channelRoot($account, $mapper, $conversationId);
            } catch (XInboxReadSkipped|ConnectionException) {
                $unread->push($conversationId);

                continue;
            } catch (XInboxReadFailed $exception) {
                if (! $exception->refusesResource()) {
                    $unread->push($conversationId);

                    continue;
                }

                $publication = null;
            }

            $roots[$conversationId] = filled($publication);
            $publications[$conversationId] = $publication;
            $this->roots->remember($account, $conversationId, $roots[$conversationId]);
        }

        return [$roots, $publications, $unread];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $tweets
     * @param  array<string, bool>  $roots
     * @param  array<string, DiscoveredPublication|null>  $publications
     * @return list<IncomingMessage>
     */
    private function messages(SocialAccount $account, XMentionMapper $mapper, Collection $tweets, array $roots, array $publications): array
    {
        $kinds = collect(app(InboxDrivers::class)->kindsFor($account));

        return $tweets
            ->map(function (array $tweet) use ($mapper, $roots, $publications): IncomingMessage {
                $conversationId = (string) data_get($tweet, 'conversation_id');

                if (! XMentionMapper::isRoot($tweet) && data_get($roots, $conversationId) === true) {
                    return $mapper->comment($tweet, data_get($publications, $conversationId));
                }

                return $mapper->mention($tweet);
            })
            ->filter(fn (IncomingMessage $message): bool => $kinds->contains($message->kind))
            ->values()
            ->all();
    }

    /**
     * @throws XInboxReadSkipped
     * @throws XInboxReadFailed
     */
    private function channelRoot(SocialAccount $account, XMentionMapper $mapper, string $conversationId): ?DiscoveredPublication
    {
        $response = $this->chargedInboxRead(
            $account,
            Operation::XPostRead,
            XBilledResources::POST,
            1,
            fn (): Response => $this->get($account, "/tweets/{$conversationId}", [
                'tweet.fields' => 'created_at,author_id,attachments',
                'expansions' => 'attachments.media_keys',
                'media.fields' => 'url,preview_image_url,type',
            ]),
            fn (Response $response): array => Arr::wrap(transform($response->json('data.id'), fn (mixed $id): string => (string) $id)),
        );

        $root = (array) $response->json('data', []);

        if ((string) data_get($root, 'author_id') !== $account->platform_user_id) {
            return null;
        }

        return $mapper->publication($root, $response->collect('includes.media')->keyBy('media_key'));
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws XInboxReadFailed
     */
    private function get(SocialAccount $account, string $path, array $query): Response
    {
        $response = $this->socialHttp()
            ->withToken($account->access_token)
            ->get(config('trypost.platforms.x.api').$path, Arr::where($query, fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw XInboxReadFailed::fromApiResponse($response);
        }

        return $response;
    }

    /**
     * @throws ReplyNotAllowedException
     * @throws DeliveryUnconfirmedException
     */
    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentReply
    {
        try {
            $response = $this->chargedInboxWrite(
                $account,
                XPublishCost::segmentOperation($text),
                $parent,
                "x-inbox-reply:{$parent->id}:".sha1($text),
                fn (): Response => $this->post($account, '/tweets', ['text' => $text, 'reply' => ['in_reply_to_tweet_id' => $parent->platform_message_id]]),
                fn (Response $response): ?string => transform($response->json('data.id'), fn (mixed $id): string => (string) $id),
            );
        } catch (XPublishException $exception) {
            if ($exception->platformErrorCode === ProblemType::NotAuthorizedForResource->value) {
                throw new ReplyNotAllowedException('X only takes API replies to posts that mention the account or are in its threads.', previous: $exception);
            }

            throw $exception;
        }

        $id = (string) $response->json('data.id');

        return new SentReply(
            platformMessageId: $id,
            platformUrl: XMentionMapper::statusUrl((string) $account->username, $id),
            platformCreatedAt: CarbonImmutable::now(),
        );
    }

    public function replyLength(SocialAccount $account): int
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
    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentReply
    {
        $participantId = $this->participantId($account, $conversation);

        $response = $this->chargedInboxWrite(
            $account,
            Operation::XDmCreate,
            $conversation,
            "x-inbox-dm:{$conversation->id}:".sha1($text),
            fn (): Response => $this->post($account, "/dm_conversations/with/{$participantId}/messages", ['text' => $text]),
            fn (Response $response): ?string => transform($response->json('data.dm_event_id'), fn (mixed $id): string => (string) $id),
        );

        return new SentReply(
            platformMessageId: (string) $response->json('data.dm_event_id'),
            platformUrl: null,
            platformCreatedAt: CarbonImmutable::now(),
        );
    }

    /** X names a 1:1 conversation by its two user ids joined by a dash. */
    private function participantId(SocialAccount $account, InboxConversation $conversation): string
    {
        $participantId = Str::of((string) $conversation->platform_conversation_id)
            ->explode('-')
            ->first(fn (string $id): bool => filled($id) && $id !== (string) $account->platform_user_id);

        if (blank($participantId)) {
            throw new DirectMessagesUnavailableException('The X conversation names no other participant.');
        }

        return $participantId;
    }

    /** @param array<string, mixed> $body */
    private function post(SocialAccount $account, string $path, array $body): Response
    {
        return $this->socialHttp()
            ->withToken($account->access_token)
            ->post(config('trypost.platforms.x.api').$path, $body);
    }

    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        return $text;
    }

    public function directMessageLimit(SocialAccount $account): MessageLimit
    {
        return new MessageLimit(self::DM_MAX_LENGTH, ReplyLengthUnit::Characters);
    }

    public function hasReplyWindow(): bool
    {
        return false;
    }

    public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
    {
        return null;
    }
}
