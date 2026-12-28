<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Inbox\BlueskyConvosCursor;
use App\Dto\Inbox\BlueskyFeedCursor;
use App\Dto\Inbox\BlueskyNotificationsCursor;
use App\Dto\Inbox\BlueskyNotificationsRead;
use App\Dto\Inbox\BlueskyRecordsCursor;
use App\Dto\Inbox\BlueskyRecordsRead;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\ReplyTarget\BlueskyReplyTarget;
use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Exceptions\Inbox\UndeclaredConversationKindException;
use App\Exceptions\Social\BlueskyPublishException;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\InboxHttpClient;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Social\BlueskyLexicon;
use App\Services\Social\BlueskyPdsResolver;
use App\Services\Social\BlueskyPublisher;
use App\Services\Social\ConnectionVerifier;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Query;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Replies and mentions on the channel's Bluesky posts, and its 1:1 chats.
 *
 * @see https://github.com/bluesky-social/atproto/tree/main/packages/api/lexicons/chat/bsky/convo
 */
class BlueskyInboxDriver implements DirectMessageDriver, InboxDriver, SendsDirectMessages, SendsReplies
{
    use InboxHttpClient;

    private const string REPLY_REASON = 'reply';

    private const string MENTION_REASON = 'mention';

    private const array THREAD_REASONS = [self::REPLY_REASON, self::MENTION_REASON];

    private const int PAGE_SIZE = 100;

    private const int MAX_PAGES = 20;

    private const int CHAT_PAGES = 10;

    private const int DIRECT_MESSAGE_LENGTH = 1000;

    private const int ONE_TO_ONE_MEMBERS = 2;

    /** @return list<ConversationKind> */
    public function conversationKinds(): array
    {
        return [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage];
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        return match ($kind) {
            ConversationKind::Comment => $this->pollComments($account, $cursor, $since),
            ConversationKind::Mention => $this->pollMentions($account, $cursor, $since),
            ConversationKind::DirectMessage => $this->pollDirectMessagesWithFreshSession($account, $cursor, $since),
            ConversationKind::Review => throw UndeclaredConversationKindException::for(self::class, $kind),
        };
    }

    private function pollDirectMessagesWithFreshSession(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $this->refreshSession($account);

        return $this->pollDirectMessages($account, $cursor, $since);
    }

    private function pollComments(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $this->refreshSession($account);

        $feeds = BlueskyFeedCursor::from($cursor, $since);
        $service = $account->bluesky_service;
        $notifications = $this->notifications($account, $service, $feeds->notifications, self::THREAD_REASONS);
        $records = $this->ownPosts($account, $service, $feeds->records);
        $ownReplies = $records->items
            ->filter(fn (array $record): bool => $this->isOnOwnThread($account, (string) data_get($record, 'value.reply.root.uri'))
                && ! $this->isOnOwnThread($account, (string) data_get($record, 'value.reply.parent.uri')))
            ->values();

        $replies = $notifications->items
            ->filter(fn (array $item): bool => collect(self::THREAD_REASONS)->containsStrict(data_get($item, 'reason'))
                && $this->isOnOwnThread($account, (string) data_get($item, 'record.reply.root.uri')))
            ->unique(fn (array $item): string => (string) data_get($item, 'uri'))
            ->values();
        $roots = $replies->map(fn (array $item): string => (string) data_get($item, 'record.reply.root.uri'))
            ->concat($ownReplies->map(fn (array $record): string => (string) data_get($record, 'value.reply.root.uri')))
            ->unique()
            ->values();
        $subjects = $this->subjects($roots);

        $messages = $replies->map(fn (array $item): IncomingMessage => $this->commentToMessage($account, $item, $subjects))
            ->concat($ownReplies->map(fn (array $record): IncomingMessage => $this->ownReplyToMessage($account, $record, $subjects)))
            ->values()
            ->all();

        $next = new BlueskyFeedCursor($notifications->cursor, $records->cursor);

        return InboxSyncRead::endedAt($messages, $next);
    }

    /**
     * The notifications indexed after the feed's watermark, newest first,
     * resuming the page an earlier poll stopped at.
     *
     * @param  list<string>  $reasons
     */
    private function notifications(SocialAccount $account, string $service, BlueskyNotificationsCursor $place, array $reasons): BlueskyNotificationsRead
    {
        $stopAt = $place->watermark;
        $items = collect();
        $newest = $place->newest;
        $page = $place->after;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $response = $this->readingHttp()->withToken($account->access_token)
                ->get("{$service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'?'.self::xrpcQuery([
                    'reasons' => $reasons,
                    'limit' => self::PAGE_SIZE,
                    'cursor' => $page,
                ]));

            if ($response->failed()) {
                throw BlueskyPublishException::fromApiResponse($response);
            }

            $notifications = collect((array) data_get($response->json(), 'notifications', []));
            $fresh = $notifications->takeWhile(fn (array $item): bool => CarbonImmutable::parse((string) data_get($item, 'indexedAt'))->gt($stopAt));
            $newest = NetworkTime::later($newest, $fresh->map(fn (array $item): CarbonImmutable => CarbonImmutable::parse((string) data_get($item, 'indexedAt')))->max());
            $items = $items->concat($fresh);
            $page = $fresh->count() < $notifications->count() ? null : data_get($response->json(), 'cursor');

            if (blank($page)) {
                break;
            }
        }

        return new BlueskyNotificationsRead($items, $place->endedAt($page, $newest));
    }

    /**
     * The channel's own posts written after the feed's watermark, newest
     * first, resuming the page an earlier poll stopped at. A post dated in
     * the future never moves the watermark.
     */
    private function ownPosts(SocialAccount $account, string $service, BlueskyRecordsCursor $place): BlueskyRecordsRead
    {
        $stopAt = $place->watermark;
        $records = collect();
        $newest = $place->newest;
        $page = $place->after;

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $response = $this->readingHttp()->withToken($account->access_token)
                ->get("{$service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'?'.self::xrpcQuery([
                    'repo' => $account->platform_user_id,
                    'collection' => BlueskyLexicon::FEED_POST,
                    'limit' => self::PAGE_SIZE,
                    'cursor' => $page,
                ]));

            if ($response->failed()) {
                throw BlueskyPublishException::fromApiResponse($response);
            }

            $batch = collect((array) data_get($response->json(), 'records', []));
            $fresh = $batch->takeWhile(fn (array $record): bool => filled(data_get($record, 'value.createdAt'))
                && CarbonImmutable::parse((string) data_get($record, 'value.createdAt'))->gt($stopAt));
            $newest = NetworkTime::later($newest, $fresh
                ->map(fn (array $record): CarbonImmutable => CarbonImmutable::parse((string) data_get($record, 'value.createdAt')))
                ->filter(fn (CarbonImmutable $at): bool => $at->lte(CarbonImmutable::now()))
                ->max());
            $records = $records->concat($fresh);
            $page = $fresh->count() < $batch->count() ? null : data_get($response->json(), 'cursor');

            if (blank($page)) {
                break;
            }
        }

        return new BlueskyRecordsRead($records, $place->endedAt($page, $newest));
    }

    /**
     * Mentions of the channel in someone else's thread, the replies to the
     * channel inside those threads, and the channel's own answers there. A
     * mention under the channel's own post is a comment and is left to the
     * comment poll.
     *
     * @see https://github.com/bluesky-social/atproto/blob/main/packages/bsky/lexicons/app/bsky/notification/listNotifications.json
     */
    private function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $this->refreshSession($account);

        $feeds = BlueskyFeedCursor::from($cursor, $since);
        $service = $account->bluesky_service;
        $notifications = $this->notifications($account, $service, $feeds->notifications, self::THREAD_REASONS);
        $ownPosts = $this->ownPosts($account, $service, $feeds->records);
        $records = $ownPosts->items;

        $mentions = $notifications->items
            ->filter(fn (array $item): bool => collect(self::THREAD_REASONS)->containsStrict(data_get($item, 'reason'))
                && data_get($item, 'author.did') !== $account->platform_user_id
                && ! $this->isOnOwnThread($account, $this->rootUriOf((array) data_get($item, 'record'), (string) data_get($item, 'uri'))))
            ->values();

        $knownParents = [
            ...$this->storedMessageIds($account, $records->map(fn (array $record): string => (string) data_get($record, 'value.reply.parent.uri'))->filter()->values()),
            ...$mentions->map(fn (array $item): string => (string) data_get($item, 'uri'))->all(),
        ];
        $ownReplies = $records
            ->filter(fn (array $record): bool => filled(data_get($record, 'value.reply.root.uri'))
                && ! $this->isOnOwnThread($account, (string) data_get($record, 'value.reply.root.uri'))
                && collect($knownParents)->containsStrict((string) data_get($record, 'value.reply.parent.uri')))
            ->values();

        $roots = $mentions->map(fn (array $item): string => $this->rootUriOf((array) data_get($item, 'record'), (string) data_get($item, 'uri')))->unique()->values();
        $subjects = $this->subjects($roots);

        $messages = $mentions->map(fn (array $item): IncomingMessage => $this->mentionToMessage($item, $subjects))
            ->concat($ownReplies->map(fn (array $record): IncomingMessage => $this->ownMentionReplyToMessage($account, $record)))
            ->values()
            ->all();

        $next = new BlueskyFeedCursor($notifications->cursor, $ownPosts->cursor);

        return InboxSyncRead::endedAt($messages, $next);
    }

    private function isOnOwnThread(SocialAccount $account, string $uri): bool
    {
        return Str::startsWith($uri, "at://{$account->platform_user_id}/");
    }

    /** @param array<string, mixed> $record */
    private function rootUriOf(array $record, string $uri): string
    {
        return (string) (data_get($record, 'reply.root.uri') ?: $uri);
    }

    /**
     * @param  Collection<int, string>  $uris
     * @return list<string>
     */
    private function storedMessageIds(SocialAccount $account, Collection $uris): array
    {
        if ($uris->isEmpty()) {
            return [];
        }

        return InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformIds($uris->all())
            ->pluck('platform_message_id')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, array<string, mixed>>  $subjects
     */
    private function mentionToMessage(array $item, array $subjects): IncomingMessage
    {
        $uri = (string) data_get($item, 'uri');
        $rootUri = $this->rootUriOf((array) data_get($item, 'record'), $uri);
        $root = $subjects[$rootUri] ?? [];
        $webApp = config('trypost.platforms.bluesky.web_app');
        $authorHandle = (string) data_get($item, 'author.handle');
        $rootHandle = (string) (data_get($root, 'author.handle') ?: $authorHandle);

        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: IncomingSubject::post(
                platformId: $rootUri,
                text: self::mentionSubjectText($root, $item, $rootUri === $uri),
                media: self::embedImages($root),
                url: "{$webApp}/profile/{$rootHandle}/post/".basename($rootUri),
                publishedAt: CarbonImmutable::parse((string) (data_get($root, 'indexedAt') ?: data_get($item, 'indexedAt'))),
                author: new IncomingParticipant(
                    name: self::firstFilled([data_get($root, 'author.displayName'), data_get($item, 'author.displayName'), $authorHandle]),
                    username: $rootHandle,
                    avatarUrl: data_get($root, 'author.avatar') ?? data_get($item, 'author.avatar'),
                ),
            )->withReplyTarget((new BlueskyReplyTarget((string) (data_get($item, 'record.reply.root.cid') ?: data_get($item, 'cid'))))),
            platformMessageId: $uri,
            platformParentId: data_get($item, 'reason') === self::REPLY_REASON ? (string) data_get($item, 'record.reply.parent.uri') : null,
            direction: MessageDirection::Inbound,
            authorPlatformId: data_get($item, 'author.did'),
            authorName: data_get($item, 'author.displayName') ?: $authorHandle,
            authorUsername: $authorHandle,
            authorAvatarUrl: data_get($item, 'author.avatar'),
            body: data_get($item, 'record.text'),
            media: [],
            platformUrl: "{$webApp}/profile/{$authorHandle}/post/".basename($uri),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($item, 'indexedAt')),
            replyTarget: (new BlueskyReplyTarget((string) data_get($item, 'cid'))),
        );
    }

    /**
     * The channel's answer under a stored mention. Its parent is stored, so it
     * joins the parent's conversation and the subject carries only the root.
     *
     * @param  array<string, mixed>  $record
     */
    private function ownMentionReplyToMessage(SocialAccount $account, array $record): IncomingMessage
    {
        $webApp = config('trypost.platforms.bluesky.web_app');

        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: IncomingSubject::named((string) data_get($record, 'value.reply.root.uri'))
                ->withReplyTarget((new BlueskyReplyTarget((string) data_get($record, 'value.reply.root.cid')))),
            platformMessageId: (string) data_get($record, 'uri'),
            platformParentId: (string) data_get($record, 'value.reply.parent.uri'),
            direction: MessageDirection::Outbound,
            authorPlatformId: $account->platform_user_id,
            authorName: $account->authorName(),
            authorUsername: $account->username,
            authorAvatarUrl: null,
            body: data_get($record, 'value.text'),
            media: [],
            platformUrl: "{$webApp}/profile/{$account->username}/post/".basename((string) data_get($record, 'uri')),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($record, 'value.createdAt')),
            replyTarget: (new BlueskyReplyTarget((string) data_get($record, 'cid'))),
        );
    }

    /**
     * atproto reads an array parameter as a repeated key (reasons=reply&reasons=mention),
     * not PHP's bracket form (reasons[0]=reply), which it silently ignores.
     *
     * @param  array<string, mixed>  $parameters
     */
    private static function xrpcQuery(array $parameters): string
    {
        return Query::build(collect($parameters)->reject(fn (mixed $value): bool => blank($value))->all());
    }

    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
    {
        $this->refreshSession($account);

        $conversation = $parent->conversation;
        $sent = app(BlueskyPublisher::class)->replyTo(
            $account,
            $text,
            ['uri' => (string) $parent->platform_message_id, 'cid' => self::cidOf($parent->reply_target)],
            ['uri' => $conversation->platform_conversation_id, 'cid' => self::cidOf($conversation->reply_target)],
        );

        return new SentMessage(
            platformMessageId: data_get($sent, 'uri'),
            platformUrl: data_get($sent, 'url'),
            platformCreatedAt: CarbonImmutable::now(),
            replyTarget: new BlueskyReplyTarget(data_get($sent, 'cid')),
        );
    }

    private static function cidOf(?ReplyTarget $target): string
    {
        if (! $target instanceof BlueskyReplyTarget) {
            return '';
        }

        return $target->cid;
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

    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage
    {
        $this->refreshSession($account);

        $service = $this->chatService($account);
        $response = $this->chat($account, $this->sendingHttp())->post("{$service}/xrpc/".BlueskyLexicon::CHAT_SEND_MESSAGE, [
            'convoId' => $conversation->platform_conversation_id,
            'message' => ['text' => $text],
        ]);

        if ($response->failed()) {
            throw BlueskyPublishException::fromApiResponse($response);
        }

        return new SentMessage(
            platformMessageId: "chat:{$conversation->platform_conversation_id}:".data_get($response->json(), 'id'),
            platformUrl: null,
            platformCreatedAt: CarbonImmutable::parse((string) data_get($response->json(), 'sentAt', now()->toIso8601String())),
        );
    }

    public function directMessageText(InboxConversation $conversation, string $text): string
    {
        return $text;
    }

    /**
     * Bluesky allows 1000 graphemes; counting code points is never more lenient.
     */
    public function directMessageLimit(SocialAccount $account): MessageLimit
    {
        return new MessageLimit(self::DIRECT_MESSAGE_LENGTH, ReplyLengthUnit::Characters);
    }

    public function hasReplyWindow(): bool
    {
        return false;
    }

    public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
    {
        return null;
    }

    private function chat(SocialAccount $account, PendingRequest $http): PendingRequest
    {
        return $http
            ->withToken($account->access_token)
            ->withHeaders(['atproto-proxy' => (string) config('trypost.platforms.bluesky.chat_proxy')]);
    }

    /**
     * The entryway answers chat.bsky.* with 501 MethodNotImplemented; only the
     * account's own PDS proxies them to the chat service.
     */
    private function chatService(SocialAccount $account): string
    {
        $service = $account->bluesky_service;

        return app(BlueskyPdsResolver::class)->cached($account, (string) $service, $this->readingHttp());
    }

    /**
     * Direct convos whose last message is newer than the watermark, each read
     * back to it. listConvos documents no order, so its pages are read in
     * full; group convos are never read.
     */
    private function pollDirectMessages(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $service = $this->chatService($account);
        $place = BlueskyConvosCursor::from($cursor, $since);
        $stopAt = $place->watermark;
        $messages = [];
        $newest = $place->newest;
        $page = $place->after;

        for ($i = 0; $i < self::CHAT_PAGES; $i++) {
            $response = $this->chat($account, $this->readingHttp())->get("{$service}/xrpc/".BlueskyLexicon::CHAT_LIST_CONVOS.'?'.self::xrpcQuery(['kind' => 'direct', 'limit' => self::PAGE_SIZE, 'cursor' => $page]));

            if ($response->failed()) {
                throw BlueskyPublishException::fromApiResponse($response);
            }

            foreach ((array) data_get($response->json(), 'convos', []) as $convo) {
                $lastAt = NetworkTime::parse(data_get($convo, 'lastMessage.sentAt'));

                if (collect(data_get($convo, 'members', []))->count() !== self::ONE_TO_ONE_MEMBERS || ! $lastAt?->gt($stopAt)) {
                    continue;
                }

                $newest = NetworkTime::later($newest, $lastAt);
                $messages = [...$messages, ...$this->convoMessages($account, $service, (array) $convo, $stopAt)];
            }

            $page = data_get($response->json(), 'cursor');

            if (blank($page)) {
                break;
            }
        }

        return InboxSyncRead::caughtUp($messages, $place->endedAt($page, $newest)->toString());
    }

    /**
     * @param  array<string, mixed>  $convo
     * @return list<IncomingMessage>
     */
    private function convoMessages(SocialAccount $account, string $service, array $convo, CarbonImmutable $stopAt): array
    {
        $convoId = (string) data_get($convo, 'id');
        $participant = (array) (collect((array) data_get($convo, 'members', []))->first(fn (array $member): bool => data_get($member, 'did') !== $account->platform_user_id) ?? []);
        $messages = [];
        $page = null;

        for ($i = 0; $i < self::CHAT_PAGES; $i++) {
            $response = $this->chat($account, $this->readingHttp())->get("{$service}/xrpc/".BlueskyLexicon::CHAT_GET_MESSAGES.'?'.self::xrpcQuery(['convoId' => $convoId, 'limit' => self::PAGE_SIZE, 'cursor' => $page]));

            if ($response->failed()) {
                throw BlueskyPublishException::fromApiResponse($response);
            }

            $batch = collect((array) data_get($response->json(), 'messages', []))->filter(fn (array $message): bool => filled(data_get($message, 'sentAt')));
            $fresh = $batch->filter(fn (array $message): bool => CarbonImmutable::parse((string) data_get($message, 'sentAt'))->gt($stopAt));
            $messages = [...$messages, ...$fresh->map(fn (array $message): IncomingMessage => $this->chatMessage($account, $convoId, $participant, $message))->values()->all()];
            $page = data_get($response->json(), 'cursor');

            if ($fresh->count() < $batch->count() || blank($page)) {
                break;
            }
        }

        return $messages;
    }

    /**
     * A deletedMessageView carries no text and is stored removed.
     *
     * @param  array<string, mixed>  $participant
     * @param  array<string, mixed>  $message
     */
    private function chatMessage(SocialAccount $account, string $convoId, array $participant, array $message): IncomingMessage
    {
        $isOutbound = data_get($message, 'sender.did') === $account->platform_user_id;
        $handle = data_get($participant, 'handle');
        $name = data_get($participant, 'displayName') ?: $handle;

        return new IncomingMessage(
            kind: ConversationKind::DirectMessage,
            subject: IncomingSubject::directConversation(
                platformId: $convoId,
                participant: new IncomingParticipant($name, $handle, data_get($participant, 'avatar')),
                url: config('trypost.platforms.bluesky.web_app')."/messages/{$convoId}",
            ),
            platformMessageId: "chat:{$convoId}:".data_get($message, 'id'),
            platformParentId: null,
            direction: MessageDirection::fromSentByChannel($isOutbound),
            authorPlatformId: (string) data_get($message, 'sender.did'),
            authorName: $isOutbound ? $account->authorName() : $name,
            authorUsername: $isOutbound ? $account->username : $handle,
            authorAvatarUrl: $isOutbound ? null : data_get($participant, 'avatar'),
            body: data_get($message, 'text'),
            media: [],
            platformUrl: null,
            platformCreatedAt: CarbonImmutable::parse((string) data_get($message, 'sentAt')),
            removed: ! Arr::exists($message, 'text'),
        );
    }

    private function refreshSession(SocialAccount $account): void
    {
        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }
    }

    /**
     * @param  Collection<int, string>  $uris
     * @return array<string, array<string, mixed>>
     */
    private function subjects(Collection $uris): array
    {
        $appview = config('trypost.platforms.bluesky.public_appview');

        return $uris->chunk(25)->flatMap(function (Collection $chunk) use ($appview): array {
            $response = $this->readingHttp()->get("{$appview}/xrpc/".BlueskyLexicon::GET_POSTS.'?'.self::xrpcQuery(['uris' => $chunk->values()->all()]));

            return collect(self::postsOf($response))
                ->keyBy(fn (array $post): string => (string) data_get($post, 'uri'))
                ->all();
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    private static function postsOf(Response $response): array
    {
        if (! $response->successful()) {
            return [];
        }

        return (array) data_get($response->json(), 'posts', []);
    }

    /** @param array<string, array<string, mixed>> $subjects */
    private function commentToMessage(SocialAccount $account, array $item, array $subjects): IncomingMessage
    {
        $rootUri = (string) data_get($item, 'record.reply.root.uri');
        $parentUri = (string) data_get($item, 'record.reply.parent.uri');
        $webApp = config('trypost.platforms.bluesky.web_app');
        $authorHandle = (string) data_get($item, 'author.handle');

        return new IncomingMessage(
            kind: ConversationKind::Comment,
            subject: $this->subject($account, $rootUri, (string) data_get($item, 'record.reply.root.cid'), $subjects),
            platformMessageId: (string) data_get($item, 'uri'),
            platformParentId: $parentUri === $rootUri ? null : $parentUri,
            direction: MessageDirection::fromSentByChannel($account->isAuthor((string) data_get($item, 'author.did'))),
            authorPlatformId: data_get($item, 'author.did'),
            authorName: data_get($item, 'author.displayName') ?: $authorHandle,
            authorUsername: $authorHandle,
            authorAvatarUrl: data_get($item, 'author.avatar'),
            body: data_get($item, 'record.text'),
            media: [],
            platformUrl: "{$webApp}/profile/{$authorHandle}/post/".basename((string) data_get($item, 'uri')),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($item, 'indexedAt')),
            replyTarget: (new BlueskyReplyTarget((string) data_get($item, 'cid'))),
        );
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, array<string, mixed>>  $subjects
     */
    private function ownReplyToMessage(SocialAccount $account, array $record, array $subjects): IncomingMessage
    {
        $rootUri = (string) data_get($record, 'value.reply.root.uri');
        $parentUri = (string) data_get($record, 'value.reply.parent.uri');
        $webApp = config('trypost.platforms.bluesky.web_app');

        return new IncomingMessage(
            kind: ConversationKind::Comment,
            subject: $this->subject($account, $rootUri, (string) data_get($record, 'value.reply.root.cid'), $subjects),
            platformMessageId: (string) data_get($record, 'uri'),
            platformParentId: $parentUri === $rootUri ? null : $parentUri,
            direction: MessageDirection::Outbound,
            authorPlatformId: $account->platform_user_id,
            authorName: $account->authorName(),
            authorUsername: $account->username,
            authorAvatarUrl: null,
            body: data_get($record, 'value.text'),
            media: [],
            platformUrl: "{$webApp}/profile/{$account->username}/post/".basename((string) data_get($record, 'uri')),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($record, 'value.createdAt')),
            replyTarget: (new BlueskyReplyTarget((string) data_get($record, 'cid'))),
        );
    }

    /**
     * @param  array<string, mixed>  $post
     * @return list<IncomingMedia>
     */
    private static function embedImages(array $post): array
    {
        return collect((array) data_get($post, 'embed.images', []))->map(fn (array $image): IncomingMedia => IncomingMedia::image((string) data_get($image, 'thumb')))->values()->all();
    }

    /** @param array<string, array<string, mixed>> $subjects */
    private function subject(SocialAccount $account, string $rootUri, string $rootCid, array $subjects): IncomingSubject
    {
        $root = $subjects[$rootUri] ?? [];
        $webApp = config('trypost.platforms.bluesky.web_app');

        return IncomingSubject::channelPost(
            platformId: $rootUri,
            text: data_get($root, 'record.text'),
            media: self::embedImages($root),
            url: "{$webApp}/profile/{$account->username}/post/".basename($rootUri),
            publishedAt: NetworkTime::parse(data_get($root, 'indexedAt')),
            remoteId: basename($rootUri),
        )->withReplyTarget((new BlueskyReplyTarget($rootCid)));
    }

    /**
     * The root post's own text; a mention that is itself the root carries it.
     *
     * @param  array<string, mixed>  $root
     * @param  array<string, mixed>  $item
     */
    private static function mentionSubjectText(array $root, array $item, bool $isRoot): ?string
    {
        if (filled(data_get($root, 'record.text')) || ! $isRoot) {
            return data_get($root, 'record.text');
        }

        return data_get($item, 'record.text');
    }

    /**
     * @param  list<mixed>  $candidates
     */
    private static function firstFilled(array $candidates): ?string
    {
        return transform(collect($candidates)->first(fn (mixed $value): bool => filled($value)), fn (mixed $value): string => (string) $value);
    }
}
