<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\InboxWebhookEvents;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\InstagramTagsCursor;
use App\Dto\Inbox\ReplyTarget\InstagramReplyTarget;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Exceptions\Social\InstagramPublishException;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxSyncBudget;
use App\Support\Inbox\NetworkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * An Instagram account connected through its Facebook Page, which talks to
 * the Page on graph.facebook.com: it reads tags, gets mention events and
 * finds a commenter's picture through Business Discovery.
 */
class InstagramFacebookInboxDriver extends InstagramInboxDriver
{
    private const int MAX_TAG_PAGES = 5;

    private const string TAG_FIELDS = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,username';

    /**
     * The media other accounts tagged the channel in (photo tags), newest
     * first, read as mentions. The edge is documented for Facebook Login only
     * and takes no time filter, so media older than the watermark end the
     * read; it returns cursors without `next`, so a page continues while it
     * carries an `after` cursor.
     *
     * @see https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-user/tags
     */
    protected function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        $place = InstagramTagsCursor::from($cursor, $since);
        $stopAt = $place->watermark;
        $messages = [];
        $newest = $place->newest;
        $after = $place->after;

        for ($page = 0; $page < self::MAX_TAG_PAGES; $page++) {
            $body = $this->graphGet($account, "{$account->platform->graphApiUrl()}/{$account->platform_user_id}/tags", [
                'fields' => self::TAG_FIELDS,
                'limit' => self::PAGE_SIZE,
                'after' => $after,
            ]);
            $listed = (array) data_get($body, 'data', []);
            $fresh = collect($listed)->filter(fn (array $media): bool => filled(data_get($media, 'timestamp')) && CarbonImmutable::parse((string) data_get($media, 'timestamp'))->gt($stopAt));

            foreach ($fresh as $media) {
                $mediaId = (string) data_get($media, 'id');
                $taggedAt = CarbonImmutable::parse((string) data_get($media, 'timestamp'));
                $newest = NetworkTime::later($newest, $taggedAt);

                if (filled($mediaId)) {
                    $messages[] = $this->mediaMention($account, $this->mentionSubject($mediaId, $media), $media, InstagramReplyTarget::tagged($mediaId));
                }
            }

            $after = null;

            if (filled($listed) && $fresh->count() === collect($listed)->count()) {
                $after = data_get($body, 'paging.cursors.after');
            }

            if (blank($after) || app(InboxSyncBudget::class)->isExhausted()) {
                break;
            }
        }

        $next = $place->endedAt($after, $newest);

        return InboxSyncRead::endedAt($messages, $next);
    }

    /** @param array<string, mixed> $value */
    protected function commentOnOtherMedia(SocialAccount $account, array $value, string $mediaId, CarbonImmutable $createdAt): ?IncomingMessage
    {
        return null;
    }

    /**
     * One `mentions` change (Facebook Login): a caption mention carries the
     * media id, a comment mention the comment id too. Neither carries the
     * content, so it is read back; one that cannot be read (comments turned
     * off, media gone) cannot be answered and is dropped.
     *
     * @see https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/mentioned_media.md
     * @see https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/mentioned_comment.md
     *
     * @param  array<string, mixed>  $value
     */
    public function mentionWebhookEvents(SocialAccount $account, array $value): InboxWebhookEvents
    {
        $mediaId = (string) data_get($value, 'media_id');
        $commentId = (string) data_get($value, 'comment_id');

        if (blank($mediaId)) {
            return new InboxWebhookEvents;
        }

        $url = "{$account->platform->graphApiUrl()}/{$account->instagramAccountId()}";

        try {
            $body = $this->graphGet($account, $url, ['fields' => self::mentionFields($mediaId, $commentId)]);
        } catch (InstagramPublishException) {
            return new InboxWebhookEvents;
        }

        $media = (array) data_get($body, self::mentionedMediaPath($commentId), []);
        $subject = $this->mentionSubject($mediaId, $media);

        if (blank($commentId)) {
            return new InboxWebhookEvents([$this->mediaMention($account, $subject, $media, InstagramReplyTarget::caption($mediaId))]);
        }

        $comment = (array) data_get($body, 'mentioned_comment', []);
        $username = transform(data_get($comment, 'from.username'), fn (mixed $name): string => (string) $name);

        return new InboxWebhookEvents([new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: $subject,
            platformMessageId: $commentId,
            platformParentId: null,
            direction: MessageDirection::Inbound,
            authorPlatformId: transform(data_get($comment, 'from.id'), fn (mixed $id): string => (string) $id),
            authorName: $username,
            authorUsername: $username,
            authorAvatarUrl: $this->authorAvatar($account, $username),
            body: data_get($comment, 'text'),
            media: [],
            platformUrl: $subject->url,
            platformCreatedAt: NetworkTime::parseOrNow(data_get($comment, 'timestamp')),
            replyTarget: InstagramReplyTarget::comment($mediaId, $commentId),
        )]);
    }

    private static function mentionFields(string $mediaId, string $commentId): string
    {
        if (filled($commentId)) {
            return "mentioned_comment.comment_id({$commentId}){id,text,timestamp,from{id,username},media{id,caption,media_url,thumbnail_url,permalink,username,timestamp}}";
        }

        return "mentioned_media.media_id({$mediaId}){id,caption,media_type,media_url,thumbnail_url,timestamp,username}";
    }

    /**
     * A commenter's picture, for a channel connected through Facebook only:
     * Business Discovery answers for professional accounts and does not exist
     * on Instagram Login. One read per person, kept (a person without a
     * professional account too) for a week, so a busy post costs one call per
     * author. Instagram refusing the person (not professional, not found) is
     * kept as no picture; a failed request only leaves it out and is asked again.
     *
     * @see https://developers.facebook.com/docs/instagram-platform/instagram-api-with-facebook-login/business-discovery
     */
    protected function authorAvatar(SocialAccount $account, ?string $username): ?string
    {
        if (blank($username)) {
            return null;
        }

        $key = "inbox:instagram-avatar:{$account->id}:{$username}";
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return data_get($cached, 'url');
        }

        try {
            $body = $this->graphGet($account, "{$account->platform->graphApiUrl()}/{$account->instagramAccountId()}", [
                'fields' => "business_discovery.username({$username}){profile_picture_url}",
            ]);
        } catch (InstagramPublishException) {
            $body = [];
        } catch (Throwable) {
            return null;
        }

        $url = data_get($body, 'business_discovery.profile_picture_url');
        Cache::put($key, ['url' => $url], now()->addWeek());

        return $url;
    }

    /**
     * A Page's subscribed_fields cannot carry Instagram fields: `comments`,
     * `mentions` and `messages` come from the app's `instagram` subscription,
     * and subscribing the Page (with `feed`) installs the app on it.
     *
     * @see https://developers.facebook.com/docs/graph-api/reference/page/subscribed_apps/
     * @see https://developers.facebook.com/docs/instagram-platform/webhooks
     */
    public function subscribeWebhooks(SocialAccount $account): bool
    {
        $body = $this->subscribePageFields($account, config('trypost.platforms.facebook.graph_api'), (string) data_get($account->meta, 'page_id'), ['feed']);

        return $this->acceptedSubscription($body);
    }

    private static function mentionedMediaPath(string $commentId): string
    {
        if (blank($commentId)) {
            return 'mentioned_media';
        }

        return 'mentioned_comment.media';
    }
}
