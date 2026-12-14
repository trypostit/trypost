<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Dto\MediaItem;
use App\Dto\Post\ThreadSegmentToPublish;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;

final class XPublishCost
{
    public static function segmentOperation(string $sanitizedText): Operation
    {
        if (self::sanitizer()->containsXLink($sanitizedText)) {
            return Operation::XPostCreateWithLink;
        }

        return Operation::XPostCreate;
    }

    /**
     * @return list<string>
     */
    public static function sentTexts(Post $post): array
    {
        return [
            (string) self::sanitizer()->forPost($post),
            ...Arr::pluck(Arr::take(ThreadReplies::toPublish($post), $post->sentReplyCount()), 'text'),
        ];
    }

    /**
     * An alt text sent before is counted again: only X tells, as the post goes
     * out, whether it still has the media or the file is uploaded and its alt
     * text paid again.
     */
    public static function segmentMicros(ThreadSegmentToPublish $segment): int
    {
        $createMicros = self::segmentOperation($segment->text)->priceMicros();

        if (filled($segment->poll)) {
            return $createMicros;
        }

        $altTextCount = $segment->media
            ->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))
            ->count();

        return $createMicros + Operation::XMediaMetadataCreate->costMicros($altTextCount);
    }

    private static function sanitizer(): ContentSanitizer
    {
        return app(ContentSanitizer::class);
    }
}
