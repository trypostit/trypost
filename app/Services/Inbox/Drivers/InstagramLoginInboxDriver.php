<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers;

use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Exceptions\Social\InstagramPublishException;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\Meta\GraphError;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * An Instagram account connected through Instagram Login, which talks to
 * graph.instagram.com as the account.
 */
class InstagramLoginInboxDriver extends InstagramInboxDriver
{
    /**
     * Instagram Login has no tag read: its mentions arrive by webhook only.
     */
    protected function pollMentions(SocialAccount $account, ?string $cursor, CarbonImmutable $since): InboxSyncRead
    {
        return InboxSyncRead::caughtUp([], $cursor);
    }

    /** @param array<string, mixed> $value */
    protected function commentOnOtherMedia(SocialAccount $account, array $value, string $mediaId, CarbonImmutable $createdAt): ?IncomingMessage
    {
        if ($this->ownsMedia($account, $mediaId)) {
            return null;
        }

        return $this->foreignCommentMention($account, $value, $mediaId, $createdAt);
    }

    /**
     * Instagram Login has no mention event: a mention arrives as a comment on
     * media the channel does not own. Instagram returns the media `owner` only
     * to the account that created it, so media read without the channel as its
     * owner, that it may not read or that does not exist for it is not the
     * channel's; any other error propagates, so nothing is filed on a guess.
     *
     * @see https://developers.facebook.com/docs/instagram-platform/reference/instagram-media/
     */
    private function ownsMedia(SocialAccount $account, string $mediaId): bool
    {
        if (InboxConversation::query()->where('social_account_id', $account->id)->wherePlatformId($mediaId)->storedWithSubject(ConversationKind::Comment)->exists()
            || AnalyticsPublication::query()->where('social_account_id', $account->id)->where('remote_id', $mediaId)->exists()
            || Post::query()->where('social_account_id', $account->id)->where('platform_post_id', $mediaId)->exists()) {
            return true;
        }

        try {
            $media = $this->graphGet($account, "{$account->platform->graphApiUrl()}/{$mediaId}", ['fields' => 'id,owner{id}']);
        } catch (InstagramPublishException $exception) {
            if (self::isNotTheChannels($exception)) {
                return false;
            }

            throw $exception;
        }

        $ownerId = (string) data_get($media, 'owner.id');
        $accountId = $account->instagramAccountId();

        return $ownerId !== '' && (blank($accountId) || $ownerId === $accountId);
    }

    /**
     * The channel may not read the media (permission errors 10 and 200-299),
     * or the media does not exist for it (100 with subcode 33), so it is not
     * the channel's.
     *
     * @see https://developers.facebook.com/docs/graph-api/guides/error-handling/
     */
    private static function isNotTheChannels(InstagramPublishException $exception): bool
    {
        $body = json_decode((string) $exception->rawResponse, true);

        return GraphError::isPermissionDenied(is_array($body) ? $body : null)
            || GraphError::isMissingObject(is_array($body) ? $body : null);
    }

    /** @param array<string, mixed> $value */
    private function foreignCommentMention(SocialAccount $account, array $value, string $mediaId, CarbonImmutable $createdAt): IncomingMessage
    {
        $username = transform(data_get($value, 'from.username'), fn (mixed $name): string => (string) $name);

        return new IncomingMessage(
            kind: ConversationKind::Mention,
            subject: new IncomingSubject(
                platformId: $mediaId,
                text: null,
                media: [],
                url: null,
                publishedAt: null,
                remoteId: null,
                participantName: $username,
                participantUsername: $username,
            ),
            platformMessageId: (string) data_get($value, 'id'),
            platformParentId: filled(data_get($value, 'parent_id')) ? (string) data_get($value, 'parent_id') : null,
            direction: MessageDirection::fromSentByChannel($this->isOwn($account, $value)),
            authorPlatformId: transform(data_get($value, 'from.id'), fn (mixed $id): string => (string) $id),
            authorName: $username,
            authorUsername: $username,
            authorAvatarUrl: $this->isOwn($account, $value) ? null : $this->authorAvatar($account, $username),
            body: data_get($value, 'text'),
            media: [],
            platformUrl: null,
            platformCreatedAt: $createdAt,
            meta: ['media_id' => $mediaId, 'comment_id' => (string) data_get($value, 'id')],
        );
    }

    /**
     * Business Discovery, the only read of a commenter's picture, does not
     * exist on Instagram Login.
     */
    protected function authorAvatar(SocialAccount $account, ?string $username): ?string
    {
        return null;
    }

    public function subscribeWebhooks(SocialAccount $account): bool
    {
        $graph = config('trypost.platforms.instagram.graph_api');
        $body = $this->graphPost($account, "{$graph}/me/subscribed_apps", [
            'subscribed_fields' => Arr::join(['comments', 'live_comments', ...$this->directMessageWebhookFields($account, 'messages', 'message_reactions')], ','),
        ]);

        return $this->acceptedSubscription($body);
    }
}
