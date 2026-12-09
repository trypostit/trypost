<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Dto\MediaItem;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\WalletOperation;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class XPublishCost
{
    /**
     * Pass the text X receives (`ContentSanitizer::sanitize()`): a defused
     * link is not a link. A segment with media and no link is a plain post
     * until X confirms how it bills one.
     */
    public static function segmentOperation(string $sanitizedText): WalletOperation
    {
        if (app(ContentSanitizer::class)->containsXLink($sanitizedText)) {
            return WalletOperation::XPostCreateWithUrl;
        }

        return WalletOperation::XPostCreate;
    }

    public static function remainingMicros(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $live = count(ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash')));

        $rootMicros = self::segmentMicros((string) app(ContentSanitizer::class)->forPost($post), $post->mediaItems, $post->content_type === ContentType::XPoll);
        $replyMicros = Arr::map($replies, fn (array $reply): int => self::segmentMicros($reply['text'], $reply['media'], filled($reply['poll'])));

        return (int) collect([$rootMicros, ...$replyMicros])->slice($live)->sum();
    }

    /**
     * A poll sends no media, so it sends no alt text either.
     *
     * @param  Collection<int, MediaItem>  $media
     */
    private static function segmentMicros(string $text, Collection $media, bool $isPoll): int
    {
        $create = self::segmentOperation($text)->priceMicros();

        if ($isPoll) {
            return $create;
        }

        $altTexts = $media->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))->count();

        return $create + WalletOperation::XMediaMetadataCreate->costOf($altTexts);
    }
}
