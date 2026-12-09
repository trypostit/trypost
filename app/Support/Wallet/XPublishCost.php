<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Actions\Wallet\ChargeWallet;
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

    public static function createKey(Post $post, int $segment, string $hash): string
    {
        return "x_post:{$post->id}:{$segment}:{$hash}";
    }

    public static function rootHash(Post $post): string
    {
        return ThreadProgress::hash((string) app(ContentSanitizer::class)->forPost($post), $post->mediaItems->map(fn (MediaItem $item): string => $item->id)->all());
    }

    /** A segment whose create still holds a charge (kept after X never answered) is paid already. */
    public static function remainingMicros(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $live = count(ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash')));

        $segments = [
            ['text' => (string) app(ContentSanitizer::class)->forPost($post), 'media' => $post->mediaItems, 'poll' => $post->content_type === ContentType::XPoll, 'hash' => self::rootHash($post)],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled($reply['poll'])]),
        ];

        return (int) collect($segments)
            ->slice($live)
            ->sum(fn (array $segment, int $position): int => self::segmentMicros($post, $position, $segment));
    }

    /**
     * A poll sends no media, so it sends no alt text either.
     *
     * @param  array{text: string, media: Collection<int, MediaItem>, poll: bool, hash: string}  $segment
     */
    private static function segmentMicros(Post $post, int $position, array $segment): int
    {
        $create = self::createMicros($post, $position, $segment);

        if ($segment['poll']) {
            return $create;
        }

        $altTexts = $segment['media']->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))->count();

        return $create + WalletOperation::XMediaMetadataCreate->costOf($altTexts);
    }

    /**
     * @param  array{text: string, hash: string}  $segment
     */
    private static function createMicros(Post $post, int $position, array $segment): int
    {
        if (app(ChargeWallet::class)->hasStandingCharge($post->workspace->account, self::createKey($post, $position, $segment['hash']))) {
            return 0;
        }

        return self::segmentOperation($segment['text'])->priceMicros();
    }
}
