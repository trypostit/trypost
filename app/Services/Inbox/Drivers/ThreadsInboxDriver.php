<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\InboxWebhookEvents;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\SentMessage;
use App\Dto\Inbox\ThreadsMentionsCursor;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Exceptions\Inbox\UndeclaredConversationKindException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\Social\ThreadsPublishException;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\MetaGraphRequests;
use App\Services\Inbox\Concerns\ScansRecentPublications;
use App\Services\Inbox\Contracts\DeletesOwnReplies;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\ReceivesInboxWebhooks;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\InboxSyncBudget;
use App\Services\Social\ThreadsPublisher;
use App\Support\Inbox\GraphPage;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

/**
 * Replies to the channel's Threads posts. Webhooks are subscribed in the App
 * Dashboard only, so there is nothing to subscribe per account.
 *
 * @see https://developers.facebook.com/docs/threads/webhooks
 * @see https://developers.facebook.com/documentation/threads/retrieve-and-manage-replies/replies-and-conversations.md
 * @see https://developers.facebook.com/docs/threads/retrieve-and-manage-replies
 */
class ThreadsInboxDriver implements DeletesOwnReplies, InboxDriver, ReceivesInboxWebhooks, SendsReplies
{
    use MetaGraphRequests, ScansRecentPublications;

    private const string REPLY_FIELDS = 'id,text,username,permalink,timestamp,replied_to,root_post,is_reply_owned_by_me,profile_picture_url,hide_status';

    private const int MAX_CONVERSATION_PAGES = 10;

    private const string MENTION_FIELDS = 'id,text,username,permalink,timestamp,media_type,media_url,thumbnail_url,is_reply,root_post,replied_to,profile_picture_url';

    /** The earliest `since` the mentions edge accepts. */
    private const int MENTIONS_SINCE_MINIMUM = 1688540400;

    private const int MAX_MENTION_PAGES = 10;

    /** @return list<ConversationKind> */
    public function conversationKinds(): array
    {
        return [ConversationKind::Comment, ConversationKind::Mention];
    }

    public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        return match ($kind) {
            ConversationKind::Comment => $this->pollComments($account, $cursor, $since),
            ConversationKind::Mention => $this->pollMentions($account, $cursor, $since),
            ConversationKind::DirectMessage, ConversationKind::Review => throw UndeclaredConversationKindException::for(self::class, $kind),
        };
    }

    private function pollComments(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $graph = config('trypost.platforms.threads.graph_api');

        return $this->scanPublications($account, $cursor, $since, function (DiscoveredPublication $publication) use ($graph, $account): array {
            $subject = IncomingSubject::channelPublication($publication);
            $messages = [];
            $after = null;

            for ($page = 0; $page < self::MAX_CONVERSATION_PAGES; $page++) {
                $body = $this->graphGet($account, "{$graph}/{$publication->providerPostId}/conversation", [
                    'fields' => self::REPLY_FIELDS,
                    'after' => $after,
                ]);

                foreach ((array) data_get($body, 'data', []) as $reply) {
                    $messages[] = $this->commentToMessage(
                        $subject,
                        $reply,
                        $publication->providerPostId,
                        data_get($reply, 'is_reply_owned_by_me') === true,
                    );
                }

                $after = GraphPage::after($body);

                if (blank($after)) {
                    break;
                }
            }

            return $messages;
        });
    }

    /**
     * One `replies` value of a Threads webhook delivery.
     *
     * @param  array<string, mixed>  $value
     */
    public function webhookEvents(SocialAccount $account, array $value): InboxWebhookEvents
    {
        $rootId = (string) data_get($value, 'root_post.id');

        if (blank(data_get($value, 'id')) || blank($rootId)) {
            return new InboxWebhookEvents;
        }

        if ((string) data_get($value, 'root_post.owner_id') !== (string) $account->platform_user_id) {
            return $this->mentionReplyEvents($account, $value, $rootId);
        }

        return new InboxWebhookEvents([$this->commentToMessage(
            $this->webhookSubject($rootId),
            $value,
            $rootId,
            filled($account->username) && data_get($value, 'username') === $account->username,
        )]);
    }

    /** @param array<string, mixed> $value */
    private function mentionReplyEvents(SocialAccount $account, array $value, string $rootId): InboxWebhookEvents
    {
        if (! self::answersStoredMessage($account, $value)) {
            return new InboxWebhookEvents;
        }

        return new InboxWebhookEvents([$this->mentionMessage($account, $value, IncomingSubject::named($rootId), (string) data_get($value, 'replied_to.id'))]);
    }

    /**
     * One `mentions` value of a Threads webhook delivery. A mention in a reply
     * on the channel's own post is a comment, delivered by `replies`.
     *
     * @see https://developers.facebook.com/documentation/threads/webhooks.md
     *
     * @param  array<string, mixed>  $value
     */
    public function mentionWebhookEvents(SocialAccount $account, array $value): InboxWebhookEvents
    {
        if (blank(data_get($value, 'id')) || $this->isOnOwnPost($account, $value)) {
            return new InboxWebhookEvents;
        }

        return new InboxWebhookEvents([$this->toMentionMessage($account, $value)]);
    }

    /**
     * Whether a reply on someone else's post answers a message this channel
     * keeps (its answer under a mention).
     *
     * @param  array<string, mixed>  $value
     */
    public static function answersStoredMessage(SocialAccount $account, array $value): bool
    {
        $parentId = (string) data_get($value, 'replied_to.id');

        return filled($parentId) && InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformId($parentId)
            ->exists();
    }

    /**
     * Reads newest first between the watermark and now. A poll that stops
     * before the last page (its page limit or its budget) keeps that window
     * and the page it reached, so the next poll reads the older mentions
     * before it moves the watermark.
     *
     * @see https://developers.facebook.com/documentation/threads/threads-mentions.md
     */
    private function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $graph = config('trypost.platforms.threads.graph_api');
        $place = ThreadsMentionsCursor::from($cursor, $since);
        $from = max(self::MENTIONS_SINCE_MINIMUM, $place->since);
        $newest = max(self::MENTIONS_SINCE_MINIMUM, $place->newest);
        $after = $place->after;
        $messages = [];

        for ($page = 0; $page < self::MAX_MENTION_PAGES; $page++) {
            $body = $this->graphGet($account, "{$graph}/{$account->platform_user_id}/mentions", [
                'fields' => self::MENTION_FIELDS,
                'since' => $from,
                'until' => $place->until,
                'after' => $after,
            ]);
            $items = (array) data_get($body, 'data', []);

            foreach ($items as $media) {
                $timestamp = NetworkTime::parse(data_get($media, 'timestamp'))?->getTimestamp();

                if (filled($timestamp) && $timestamp > $newest) {
                    $newest = $timestamp;
                }

                if (filled(data_get($media, 'id')) && ! $this->isOnOwnPost($account, $media)) {
                    $messages[] = $this->toMentionMessage($account, $media);
                }
            }

            $after = GraphPage::afterWhileFresh($body, collect($items)->count());

            if (blank($after) || app(InboxSyncBudget::class)->isExhausted()) {
                break;
            }
        }

        $next = $place->endedAt($after, $newest);

        return InboxSyncRead::endedAt($messages, $next);
    }

    /** @param array<string, mixed> $media */
    private function isOnOwnPost(SocialAccount $account, array $media): bool
    {
        $rootId = (string) data_get($media, 'root_post.id');

        if (data_get($media, 'is_reply') !== true || blank($rootId)) {
            return false;
        }

        if (filled(data_get($media, 'root_post.owner_id'))) {
            return (string) data_get($media, 'root_post.owner_id') === (string) $account->platform_user_id;
        }

        return InboxConversation::query()
            ->where('social_account_id', $account->id)
            ->where('kind', ConversationKind::Comment)
            ->wherePlatformId($rootId)
            ->exists()
            || AnalyticsPublication::query()->where('social_account_id', $account->id)->where('remote_id', $rootId)->exists();
    }

    /** @param array<string, mixed> $media */
    private function toMentionMessage(SocialAccount $account, array $media): IncomingMessage
    {
        $username = data_get($media, 'username');
        $parentId = self::answersStoredMessage($account, $media) ? (string) data_get($media, 'replied_to.id') : null;

        return $this->mentionMessage($account, $media, IncomingSubject::post(
            platformId: (string) data_get($media, 'id'),
            text: data_get($media, 'text'),
            media: IncomingMedia::imageIfFilled(data_get($media, 'thumbnail_url') ?: data_get($media, 'media_url')),
            url: data_get($media, 'permalink'),
            publishedAt: NetworkTime::parseOrNow(data_get($media, 'timestamp')),
            author: new IncomingParticipant($username, $username, data_get($media, 'profile_picture_url')),
        ), $parentId);
    }

    /** @param array<string, mixed> $media */
    private function mentionMessage(SocialAccount $account, array $media, IncomingSubject $subject, ?string $parentId): IncomingMessage
    {
        $username = data_get($media, 'username');

        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: $subject,
            platformMessageId: (string) data_get($media, 'id'),
            platformParentId: filled($parentId) ? $parentId : null,
            direction: MessageDirection::fromSentByChannel(filled($account->username) && $username === $account->username),
            authorPlatformId: null,
            authorName: $username,
            authorUsername: $username,
            authorAvatarUrl: data_get($media, 'profile_picture_url'),
            body: data_get($media, 'text'),
            media: [],
            platformUrl: data_get($media, 'permalink'),
            platformCreatedAt: NetworkTime::parseOrNow(data_get($media, 'timestamp')),
        );
    }

    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
    {
        $graph = config('trypost.platforms.threads.graph_api');
        $limit = $this->graphGet($account, "{$graph}/{$account->platform_user_id}/threads_publishing_limit", [
            'fields' => 'reply_quota_usage,reply_config',
        ]);
        $quota = (array) (data_get($limit, 'data.0') ?? $limit);
        $total = data_get($quota, 'reply_config.quota_total');

        if (filled($total) && (int) data_get($quota, 'reply_quota_usage', 0) >= (int) $total) {
            throw new ThreadsPublishException(userMessage: 'Threads reply limit reached for today.', category: ErrorCategory::RateLimit);
        }

        $published = app(ThreadsPublisher::class)->replyTo($account, $parent->platform_message_id, $text);

        return new SentMessage(
            platformMessageId: (string) data_get($published, 'id'),
            platformUrl: data_get($published, 'url'),
            platformCreatedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Threads deletes only what the connected user wrote, at most 100 a day
     * per account (threads_delete).
     *
     * @see https://developers.facebook.com/documentation/threads/posts/delete-posts
     */
    public function deleteReply(SocialAccount $account, string $platformMessageId): void
    {
        $graph = config('trypost.platforms.threads.graph_api');
        $deleted = $this->graphDelete($account, "{$graph}/{$platformMessageId}");

        if (data_get($deleted, 'success') !== true) {
            throw new ThreadsPublishException(userMessage: 'Threads did not delete the reply.', category: ErrorCategory::Unknown);
        }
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

    public function subscribeWebhooks(SocialAccount $account): bool
    {
        return true;
    }

    protected function graphException(SocialAccount $account, Response $response): SocialPublishException
    {
        return ThreadsPublishException::fromApiResponse($response);
    }

    /**
     * A comment's post is read when it is imported (ImportInboxPost), never
     * per delivery: the subject only names it.
     */
    private function webhookSubject(string $rootId): IncomingSubject
    {
        return IncomingSubject::channelPostId($rootId);
    }

    /** @param array<string, mixed> $reply */
    private function commentToMessage(IncomingSubject $subject, array $reply, string $rootId, bool $own): IncomingMessage
    {
        $parentId = (string) data_get($reply, 'replied_to.id');
        $username = data_get($reply, 'username');
        $timestamp = data_get($reply, 'timestamp');

        return new IncomingMessage(
            kind: ConversationKind::Comment,
            subject: $subject,
            platformMessageId: (string) data_get($reply, 'id'),
            platformParentId: self::parentBelowRoot($parentId, $rootId),
            direction: MessageDirection::fromSentByChannel($own),
            authorPlatformId: null,
            authorName: $username,
            authorUsername: $username,
            authorAvatarUrl: data_get($reply, 'profile_picture_url'),
            body: data_get($reply, 'text'),
            media: [],
            platformUrl: data_get($reply, 'permalink'),
            platformCreatedAt: NetworkTime::parseOrNow($timestamp),
            hidden: self::hidden($reply),
        );
    }

    /**
     * Threads hides a reply the channel hid (HIDDEN) and shows it again on
     * NOT_HUSHED or UNHUSHED; COVERED, BLOCKED and RESTRICTED come from
     * Threads or the author's standing, not from the channel, so they leave
     * the stored state alone.
     *
     * @param  array<string, mixed>  $reply
     */
    private static function hidden(array $reply): ?bool
    {
        return match (data_get($reply, 'hide_status')) {
            'HIDDEN' => true,
            'NOT_HUSHED', 'UNHUSHED' => false,
            'COVERED', 'BLOCKED', 'RESTRICTED', null => null,
        };
    }

    private static function parentBelowRoot(string $parentId, string $rootId): ?string
    {
        if (blank($parentId) || $parentId === $rootId) {
            return null;
        }

        return $parentId;
    }
}
