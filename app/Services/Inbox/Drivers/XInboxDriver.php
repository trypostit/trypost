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
use App\Exceptions\Inbox\XInboxReadSkipped;
use App\Exceptions\Social\XPublishException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\InboxHttpClient;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxReads;
use App\Services\Inbox\Drivers\X\XConversationRoots;
use App\Services\Inbox\Drivers\X\XMentionMapper;
use App\Services\Inbox\InboxDrivers;
use App\Support\Wallet\XBilledResources;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use LogicException;

/**
 * Comments and mentions come from one paid read of the channel's mentions
 * timeline, run by the first of the two kinds that syncs.
 *
 * @see https://docs.x.com/x-api/users/get-mentions
 * @see https://docs.x.com/x-api/posts/get-post-by-id
 */
class XInboxDriver implements DirectMessageDriver, InboxDriver
{
    use ChargesXInboxReads, InboxHttpClient;

    private const int PAGE_SIZE = 100;

    /** X serves at most the 800 latest mentions. */
    private const int MAX_PAGES = 8;

    private const array MENTION_KINDS = [ConversationKind::Comment, ConversationKind::Mention];

    private const string TWEET_FIELDS = 'created_at,conversation_id,in_reply_to_user_id,referenced_tweets,author_id,entities,attachments';

    public function __construct(private XConversationRoots $roots) {}

    /** @return list<ConversationKind> */
    public function kinds(): array
    {
        return [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage];
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): PollResult
    {
        if (! $this->readsMentions($account, $kind)) {
            return new PollResult([], $cursor);
        }

        try {
            return $this->pollMentions($account, $cursor, $since);
        } catch (XInboxReadSkipped) {
            return new PollResult([], $cursor, retryAt: now()->addMinutes(SyncInboxAccount::pollMinutes($account, $kind)));
        }
    }

    private function readsMentions(SocialAccount $account, ConversationKind $kind): bool
    {
        $reader = collect(app(InboxDrivers::class)->kindsFor($account))
            ->first(fn (ConversationKind $synced): bool => in_array($synced, self::MENTION_KINDS, true));

        return $reader === $kind;
    }

    /**
     * @throws XInboxReadSkipped
     */
    private function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): PollResult
    {
        $responses = [];
        $paginationToken = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->chargedInboxRead(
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

            $responses[] = $response;
            $paginationToken = $response->json('meta.next_token');

            if (blank($paginationToken)) {
                break;
            }
        }

        $newestId = head($responses)->json('meta.newest_id');

        return new PollResult($this->messages($account, XMentionMapper::fromResponses($account, $responses)), filled($newestId) ? (string) $newestId : $cursor);
    }

    /**
     * Forward from the newest post read; without one, from the later of the
     * backfill window and the moment the owner turned the inbox on.
     *
     * @return array<string, string>
     */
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
     * @return list<IncomingMessage>
     *
     * @throws XInboxReadSkipped
     */
    private function messages(SocialAccount $account, XMentionMapper $mapper): array
    {
        $replies = $mapper->tweets->reject(fn (array $tweet): bool => XMentionMapper::isRoot($tweet));
        $roots = $this->roots->known($account, $replies->map(fn (array $tweet): string => (string) data_get($tweet, 'conversation_id'))->values()->all());
        $publications = [];

        $unknown = $replies
            ->filter(fn (array $tweet): bool => (string) data_get($tweet, 'in_reply_to_user_id') === $account->platform_user_id)
            ->map(fn (array $tweet): string => (string) data_get($tweet, 'conversation_id'))
            ->reject(fn (string $conversationId): bool => array_key_exists($conversationId, $roots))
            ->unique();

        foreach ($unknown as $conversationId) {
            $publication = $this->channelRoot($account, $mapper, $conversationId);
            $roots[$conversationId] = filled($publication);
            $publications[$conversationId] = $publication;
            $this->roots->remember($account, $conversationId, $roots[$conversationId]);
        }

        $kinds = app(InboxDrivers::class)->kindsFor($account);

        return $mapper->tweets
            ->map(function (array $tweet) use ($mapper, $roots, $publications): IncomingMessage {
                $conversationId = (string) data_get($tweet, 'conversation_id');

                if (! XMentionMapper::isRoot($tweet) && data_get($roots, $conversationId) === true) {
                    return $mapper->comment($tweet, data_get($publications, $conversationId));
                }

                return $mapper->mention($tweet);
            })
            ->filter(fn (IncomingMessage $message): bool => in_array($message->kind, $kinds, true))
            ->values()
            ->all();
    }

    /**
     * Reads a conversation's root once: the channel's post comes back as its
     * publication, anyone else's (or one X no longer returns) as null.
     *
     * @throws XInboxReadSkipped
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

    /** @param array<string, mixed> $query */
    private function get(SocialAccount $account, string $path, array $query): Response
    {
        $response = $this->socialHttp()
            ->withToken($account->access_token)
            ->get(config('trypost.platforms.x.api').$path, Arr::where($query, fn (mixed $value): bool => filled($value)));

        if ($response->failed()) {
            throw XPublishException::fromApiResponse($response);
        }

        return $response;
    }

    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentReply
    {
        throw new LogicException('Replying on X is not available yet.');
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

    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentReply
    {
        throw new LogicException('Direct messages on X are not available yet.');
    }

    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        return $text;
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
}
