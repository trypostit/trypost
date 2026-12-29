<?php

declare(strict_types=1);

namespace App\Services\Inbox\Meta;

use App\Dto\Inbox\InboxReaction;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\MetaMessageParts;
use App\Dto\Inbox\MetaMessagingEndpoint;
use App\Enums\Inbox\DirectMessageContent;
use App\Enums\Inbox\MetaReactionAction;
use App\Enums\Media\Type as MediaType;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Maps what a Meta direct message carries (Instagram Login, Instagram
 * through a Facebook Page and Messenger share the shapes) into the media,
 * content and reactions the inbox stores. Only documented fields are read;
 * anything else a message carries is content Meta cannot show.
 *
 * @see https://developers.facebook.com/docs/graph-api/reference/message
 * @see https://developers.facebook.com/docs/messenger-platform/reference/webhook-events/messages
 * @see https://developers.facebook.com/documentation/instagram-platform/webhooks/examples.md
 * @see https://developers.facebook.com/documentation/instagram-platform/webhooks/new.md
 */
class MetaMessageContent
{
    private const string NODE_FIELDS = 'id,created_time,from,to,message,attachments,shares{link,name,description},story,is_unsupported';

    private const array WEBHOOK_MEDIA_TYPES = ['image' => 'image', 'sticker' => 'image', 'video' => 'video'];

    private const array WEBHOOK_POST_TYPES = ['ig_post' => 'image', 'post' => 'image', 'share' => 'image', 'ig_reel' => 'video', 'reel' => 'video'];

    private const array WEBHOOK_FILE_TYPES = ['audio', 'file'];

    public static function nodeFields(MetaMessagingEndpoint $endpoint): string
    {
        if (! $endpoint->platform->readsReactions()) {
            return self::NODE_FIELDS;
        }

        return self::NODE_FIELDS.',reactions';
    }

    /**
     * A message read from the Message node of the Conversations API.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function fromNode(array $detail, MetaMessagingEndpoint $endpoint): MetaMessageParts
    {
        $attachments = collect((array) data_get($detail, 'attachments.data', []));
        $media = $attachments->map(fn (mixed $attachment): ?IncomingMedia => self::nodeMedia($attachment))->filter()->values();
        $file = $attachments->first(fn (mixed $attachment): bool => filled(data_get($attachment, 'file_url')) && blank(self::nodeMedia($attachment)));
        $unmapped = $attachments->contains(fn (mixed $attachment): bool => blank(self::nodeMedia($attachment)) && blank(data_get($attachment, 'file_url')));
        $share = data_get($detail, 'shares.data.0');

        $content = match (true) {
            (bool) data_get($detail, 'is_unsupported', false) => self::content(DirectMessageContent::Unsupported),
            filled(data_get($detail, 'story.mention')) => self::content(DirectMessageContent::StoryMention, ['url' => data_get($detail, 'story.mention.link')]),
            filled(data_get($detail, 'story.reply_to')) => self::content(DirectMessageContent::StoryReply, ['url' => data_get($detail, 'story.reply_to.link')]),
            filled(data_get($share, 'link')) => self::content(DirectMessageContent::SharedPost, ['url' => data_get($share, 'link'), 'title' => data_get($share, 'name') ?? data_get($share, 'description')]),
            filled($share) => self::content(DirectMessageContent::Unsupported),
            filled($file) => self::content(DirectMessageContent::Attachment, ['url' => data_get($file, 'file_url'), 'title' => data_get($file, 'name')]),
            $unmapped && $media->isEmpty() => self::content(DirectMessageContent::Unsupported),
            default => null,
        };

        return new MetaMessageParts($media->all(), $content, self::nodeReactions($detail, $endpoint));
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public static function fromWebhook(array $message): MetaMessageParts
    {
        $attachments = collect((array) data_get($message, 'attachments', []));
        $media = $attachments
            ->filter(fn (mixed $attachment): bool => Arr::exists(self::WEBHOOK_MEDIA_TYPES, (string) data_get($attachment, 'type')) && filled(data_get($attachment, 'payload.url')))
            ->map(fn (array $attachment): IncomingMedia => new IncomingMedia(MediaType::from(data_get(self::WEBHOOK_MEDIA_TYPES, data_get($attachment, 'type'))), (string) data_get($attachment, 'payload.url'), null))
            ->values();
        $mention = self::ofTypes($attachments, ['story_mention']);
        $post = self::ofTypes($attachments, collect(self::WEBHOOK_POST_TYPES)->keys()->all());
        $link = self::ofTypes($attachments, ['fallback']);
        $file = self::ofTypes($attachments, self::WEBHOOK_FILE_TYPES);

        $content = match (true) {
            (bool) data_get($message, 'is_unsupported', false) => self::content(DirectMessageContent::Unsupported),
            filled($mention) => self::content(DirectMessageContent::StoryMention, ['url' => data_get($mention, 'payload.url')]),
            filled(data_get($message, 'reply_to.story')) => self::content(DirectMessageContent::StoryReply, ['url' => data_get($message, 'reply_to.story.url')]),
            filled($post) => self::content(DirectMessageContent::SharedPost, [
                'title' => data_get($post, 'payload.title'),
                'thumbnail_url' => data_get($post, 'payload.url'),
                'thumbnail_type' => data_get(self::WEBHOOK_POST_TYPES, data_get($post, 'type')),
            ]),
            filled($link) => self::content(DirectMessageContent::SharedPost, ['url' => data_get($link, 'payload.url'), 'title' => data_get($link, 'payload.title')]),
            filled($file) => self::content(DirectMessageContent::Attachment, ['url' => data_get($file, 'payload.url')]),
            $attachments->isNotEmpty() && $media->isEmpty() => self::content(DirectMessageContent::Unsupported),
            default => null,
        };

        return new MetaMessageParts($media->all(), $content);
    }

    /**
     * @param  array{url?: string|null, title?: string|null, thumbnail_url?: string|null, thumbnail_type?: string|null}  $fields
     * @return array{type: string, url?: string, title?: string, thumbnail_url?: string, thumbnail_type?: string}
     */
    private static function content(DirectMessageContent $type, array $fields = []): array
    {
        return Arr::where(['type' => $type->value, ...$fields], fn (mixed $value): bool => filled($value));
    }

    /**
     * A `message_reactions` webhook event: who reacted to which message, and
     * with what (`null` when the reaction was removed).
     *
     * @param  array<string, mixed>  $event
     */
    public static function reactionFromWebhook(array $event, string $userId): ?InboxReaction
    {
        $messageId = data_get($event, 'reaction.mid');

        if (blank($messageId) || blank($userId)) {
            return null;
        }

        return new InboxReaction(
            (string) $messageId,
            $userId,
            self::reactionEmoji($event),
        );
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private static function reactionEmoji(array $event): ?string
    {
        if (MetaReactionAction::tryFrom((string) data_get($event, 'reaction.action')) === MetaReactionAction::Unreact) {
            return null;
        }

        return data_get($event, 'reaction.emoji') ?: null;
    }

    private static function nodeMedia(mixed $attachment): ?IncomingMedia
    {
        $image = data_get($attachment, 'image_data.animated_gif_url') ?: data_get($attachment, 'image_data.url');
        $video = data_get($attachment, 'video_data.url');

        if (filled($image)) {
            return IncomingMedia::image((string) $image);
        }

        if (filled($video)) {
            return new IncomingMedia(MediaType::Video, (string) $video, null);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return list<array{emoji: string, user_id: string}>|null
     */
    private static function nodeReactions(array $detail, MetaMessagingEndpoint $endpoint): ?array
    {
        if (! $endpoint->platform->readsReactions()) {
            return null;
        }

        return collect((array) data_get($detail, 'reactions.data', []))
            ->flatMap(fn (mixed $reaction): array => collect((array) data_get($reaction, 'users', []))
                ->map(fn (mixed $user): array => ['emoji' => (string) data_get($reaction, 'emoji'), 'user_id' => (string) data_get($user, 'id')])
                ->all())
            ->filter(fn (array $reaction): bool => filled(data_get($reaction, 'emoji')))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, mixed>  $attachments
     * @param  list<string>  $types
     */
    private static function ofTypes(Collection $attachments, array $types): mixed
    {
        return $attachments->first(fn (mixed $attachment): bool => collect($types)->containsStrict(data_get($attachment, 'type')) && filled(data_get($attachment, 'payload.url')));
    }
}
