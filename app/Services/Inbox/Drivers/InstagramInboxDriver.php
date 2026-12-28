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
use App\Dto\Inbox\ReplyTarget\InstagramReplyTarget;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Inbox\UndeclaredConversationKindException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\InstagramPublishException;
use App\Exceptions\Social\SocialPublishException;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Concerns\MetaGraphRequests;
use App\Services\Inbox\Concerns\ScansRecentPublications;
use App\Services\Inbox\Concerns\SendsMetaDirectMessages;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\ReceivesInboxWebhooks;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\Meta\MetaDirectMessages;
use App\Support\Inbox\GraphPage;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;

/**
 * Comments on the channel's Instagram posts and its direct messages, shared by
 * both connection methods.
 *
 * @see https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-media/comments
 * @see https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-comment/replies
 * @see https://developers.facebook.com/docs/instagram-platform/webhooks
 */
abstract class InstagramInboxDriver implements DirectMessageDriver, InboxDriver, ReceivesInboxWebhooks, SendsDirectMessages, SendsReplies
{
    use MetaGraphRequests, ScansRecentPublications, SendsMetaDirectMessages;

    private const string COMMENT_FIELDS = 'id,text,timestamp,from{id,username},username,parent_id,hidden';

    protected const int PAGE_SIZE = 50;

    private const int MAX_COMMENT_PAGES = 10;

    private const int MAX_REPLY_PAGES = 10;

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
            ConversationKind::DirectMessage => app(MetaDirectMessages::class)->poll($account, $cursor, $since),
            ConversationKind::Review => throw UndeclaredConversationKindException::for(static::class, $kind),
        };
    }

    abstract protected function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead;

    /**
     * A webhook comment on media the channel does not own, read as a mention
     * where the connection has no mention event of its own.
     *
     * @param  array<string, mixed>  $value
     */
    abstract protected function commentOnOtherMedia(SocialAccount $account, array $value, string $mediaId, CarbonImmutable $createdAt): ?IncomingMessage;

    abstract protected function authorAvatar(SocialAccount $account, ?string $username): ?string;

    protected function pollComments(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $base = $account->platform->graphApiUrl();
        $fields = self::COMMENT_FIELDS;
        $pageSize = self::PAGE_SIZE;

        return $this->scanPublications($account, $cursor, $since, function (DiscoveredPublication $publication) use ($account, $base, $fields, $pageSize): array {
            $subject = IncomingSubject::channelPublication($publication);
            $comments = [];
            $after = null;

            for ($page = 0; $page < self::MAX_COMMENT_PAGES; $page++) {
                $body = $this->graphGet($account, "{$base}/{$publication->providerPostId}/comments", [
                    'fields' => "{$fields},replies.limit({$pageSize}){{$fields}}",
                    'limit' => $pageSize,
                    'after' => $after,
                ]);

                foreach ((array) data_get($body, 'data', []) as $comment) {
                    $comments = self::mergeComment($comments, $comment, transform(data_get($comment, 'parent_id'), fn (mixed $id): string => (string) $id));

                    foreach ($this->replies($account, $base, $comment) as $reply) {
                        $comments = self::mergeComment($comments, $reply, (string) data_get($comment, 'id'));
                    }
                }

                $after = GraphPage::after($body);

                if (blank($after)) {
                    break;
                }
            }

            return collect($comments)
                ->map(fn (array $comment): IncomingMessage => $this->commentToMessage($account, $subject, $comment, data_get($comment, 'parent_id'), CarbonImmutable::parse((string) data_get($comment, 'timestamp'))))
                ->values()
                ->all();
        });
    }

    /**
     * Media that mentions the channel in its caption or tags it, kept as the
     * mention itself.
     *
     * @param  array<string, mixed>  $media
     */
    protected function mediaMention(SocialAccount $account, IncomingSubject $subject, array $media, InstagramReplyTarget $target): IncomingMessage
    {
        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: $subject,
            platformMessageId: $subject->platformId,
            platformParentId: null,
            direction: MessageDirection::Inbound,
            authorPlatformId: null,
            authorName: data_get($media, 'username'),
            authorUsername: data_get($media, 'username'),
            authorAvatarUrl: $this->authorAvatar($account, transform(data_get($media, 'username'), fn (mixed $name): string => (string) $name)),
            body: data_get($media, 'caption'),
            media: $subject->media,
            platformUrl: $subject->url,
            platformCreatedAt: $subject->publishedAt ?? CarbonImmutable::now(),
            replyTarget: $target,
        );
    }

    /**
     * The replies embedded in a comment, then the pages after them.
     *
     * @see https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-comment/replies
     *
     * @param  array<string, mixed>  $comment
     * @return list<array<string, mixed>>
     */
    /**
     * Instagram lists a reply twice: at the top of the media's comments, with
     * its author but no parent, and under its comment, with the parent but
     * without its author. Both reads are one comment, so the fields each copy
     * carries are kept together under its id.
     *
     * @param  array<string, array<string, mixed>>  $comments
     * @param  array<string, mixed>  $comment
     * @return array<string, array<string, mixed>>
     */
    protected static function mergeComment(array $comments, array $comment, ?string $parentId): array
    {
        $id = (string) data_get($comment, 'id');
        $known = data_get($comments, $id, []);
        $merged = [...$known, ...Arr::where($comment, fn (mixed $value): bool => filled($value))];

        if (filled($parentId)) {
            $merged['parent_id'] = $parentId;
        }

        $comments[$id] = $merged;

        return $comments;
    }

    protected function replies(SocialAccount $account, string $base, array $comment): array
    {
        $commentId = (string) data_get($comment, 'id');
        $replies = collect((array) data_get($comment, 'replies.data', []))->values()->all();
        $after = GraphPage::after((array) data_get($comment, 'replies', []));

        for ($page = 0; $page < self::MAX_REPLY_PAGES && filled($after); $page++) {
            $body = $this->graphGet($account, "{$base}/{$commentId}/replies", [
                'fields' => self::COMMENT_FIELDS,
                'limit' => self::PAGE_SIZE,
                'after' => $after,
            ]);

            $replies = [...$replies, ...collect((array) data_get($body, 'data', []))->values()->all()];
            $after = GraphPage::after($body);
        }

        return $replies;
    }

    /**
     * One `comments` change of an Instagram webhook delivery. The payload
     * carries no comment time, so the entry time is stored, and it stays:
     * a later poll never moves a stored message's time.
     *
     * @param  array<string, mixed>  $value
     */
    public function webhookEvents(SocialAccount $account, array $value, int $time): InboxWebhookEvents
    {
        $mediaId = (string) data_get($value, 'media.id');

        if (blank($mediaId) || blank(data_get($value, 'id'))) {
            return new InboxWebhookEvents;
        }

        $mention = $this->commentOnOtherMedia($account, $value, $mediaId, CarbonImmutable::createFromTimestamp($time));

        if (filled($mention)) {
            return new InboxWebhookEvents([$mention]);
        }

        return new InboxWebhookEvents([
            $this->commentToMessage(
                $account,
                $this->webhookSubject($mediaId),
                $value,
                data_get($value, 'parent_id'),
                CarbonImmutable::createFromTimestamp($time),
            ),
        ]);
    }

    /**
     * A reply in a mention goes to the mentions edge, the only way to answer
     * on media the channel does not own.
     *
     * @see https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-user/mentions
     * @see https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/mentions.md
     */
    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
    {
        $root = filled($parent->root_id) ? InboxMessage::query()->findOrFail($parent->root_id) : $parent;

        if ($parent->conversation?->kind === ConversationKind::Mention) {
            $body = $this->graphSend($account, "{$account->platform->graphApiUrl()}/{$account->instagramAccountId()}/mentions", [
                ...self::mentionTarget($root),
                'message' => $text,
            ]);

            return new SentMessage(
                platformMessageId: (string) data_get($body, 'id'),
                platformUrl: null,
                platformCreatedAt: CarbonImmutable::now(),
            );
        }

        $body = $this->graphSend($account, "{$account->platform->graphApiUrl()}/{$root->platform_message_id}/replies", ['message' => $text]);

        return new SentMessage(
            platformMessageId: (string) data_get($body, 'id'),
            platformUrl: null,
            platformCreatedAt: CarbonImmutable::now(),
        );
    }

    /** @return array{media_id: string, comment_id: ?string} */
    private static function mentionTarget(InboxMessage $root): array
    {
        if ($root->reply_target instanceof InstagramReplyTarget) {
            return ['media_id' => $root->reply_target->mediaId, 'comment_id' => $root->reply_target->commentId];
        }

        return ['media_id' => (string) $root->conversation->platform_conversation_id, 'comment_id' => null];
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

    /** @param array<string, mixed> $body */
    protected function acceptedSubscription(array $body): bool
    {
        if (data_get($body, 'success') !== true) {
            throw new InstagramPublishException(userMessage: 'Instagram did not accept the webhook subscription.', category: ErrorCategory::Unknown);
        }

        return true;
    }

    protected function graphException(SocialAccount $account, Response $response): SocialPublishException
    {
        return InstagramPublishException::fromApiResponse($response);
    }

    /** @param array<string, mixed> $media */
    protected function mentionSubject(string $mediaId, array $media): IncomingSubject
    {
        $thumbnail = data_get($media, 'thumbnail_url') ?: data_get($media, 'media_url');
        $username = transform(data_get($media, 'username'), fn (mixed $name): string => (string) $name);

        return IncomingSubject::post(
            platformId: $mediaId,
            text: data_get($media, 'caption'),
            media: IncomingMedia::imageIfFilled($thumbnail),
            url: data_get($media, 'permalink'),
            publishedAt: NetworkTime::parse(data_get($media, 'timestamp')),
            author: new IncomingParticipant($username, $username, null),
        );
    }

    /**
     * A comment's post is read when it is imported (ImportInboxPost), never
     * per delivery: the subject only names it.
     */
    protected function webhookSubject(string $mediaId): IncomingSubject
    {
        return IncomingSubject::channelPostId($mediaId);
    }

    /** @param array<string, mixed> $comment */
    protected function commentToMessage(SocialAccount $account, IncomingSubject $subject, array $comment, ?string $parentId, CarbonImmutable $createdAt): IncomingMessage
    {
        $username = (string) (data_get($comment, 'from.username') ?? data_get($comment, 'username'));

        return new IncomingMessage(
            kind: ConversationKind::Comment,
            subject: $subject,
            platformMessageId: (string) data_get($comment, 'id'),
            platformParentId: filled($parentId) ? (string) $parentId : null,
            direction: MessageDirection::fromSentByChannel($this->isOwn($account, $comment)),
            authorPlatformId: transform(data_get($comment, 'from.id'), fn (mixed $id): string => (string) $id),
            authorName: $username ?: null,
            authorUsername: $username ?: null,
            authorAvatarUrl: $this->isOwn($account, $comment) ? null : $this->authorAvatar($account, $username),
            body: data_get($comment, 'text'),
            media: [],
            platformUrl: $subject->url,
            platformCreatedAt: $createdAt,
            hidden: Arr::exists($comment, 'hidden') ? (bool) data_get($comment, 'hidden') : null,
        );
    }

    /** @param array<string, mixed> $comment */
    protected function isOwn(SocialAccount $account, array $comment): bool
    {
        $accountId = $account->instagramAccountId();

        if (filled($accountId)) {
            return (string) data_get($comment, 'from.id') === $accountId;
        }

        if (blank($account->username)) {
            return false;
        }

        return self::authorUsername($comment) === $account->username;
    }

    /** @param array<string, mixed> $comment */
    private static function authorUsername(array $comment): string
    {
        if (filled(data_get($comment, 'from.username'))) {
            return (string) data_get($comment, 'from.username');
        }

        return (string) data_get($comment, 'username');
    }
}
