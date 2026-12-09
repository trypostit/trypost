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
use App\Support\Social\PublishCheckpoint;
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

    /** A reply's key names the post it answers, so a reply sent under a new parent is a new charge. */
    public static function createKey(Post $post, int $segment, string $hash, ?string $parentId): string
    {
        if (blank($parentId)) {
            return "x_post:{$post->id}:{$segment}:{$hash}";
        }

        return "x_post:{$post->id}:{$segment}:{$hash}:{$parentId}";
    }

    public static function rootHash(Post $post): string
    {
        return ThreadProgress::hash((string) app(ContentSanitizer::class)->forPost($post), $post->mediaItems->map(fn (MediaItem $item): string => $item->id)->all());
    }

    /**
     * The next segment to go out is paid already when it is the create
     * confirmed missing on X and its kept charge is the one the publisher
     * will reuse.
     */
    public static function remainingMicros(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $live = ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash'));

        $segments = [
            ['text' => (string) app(ContentSanitizer::class)->forPost($post), 'media' => $post->mediaItems, 'poll' => $post->content_type === ContentType::XPoll, 'hash' => self::rootHash($post)],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled($reply['poll'])]),
        ];

        $micros = (int) collect($segments)->slice(count($live))->sum(fn (array $segment): int => self::segmentMicros($segment));

        if (self::nextCreateIsPaid($post, $live, $segments)) {
            return $micros - self::segmentOperation($segments[count($live)]['text'])->priceMicros();
        }

        return $micros;
    }

    /**
     * @param  list<array<string, mixed>>  $live
     * @param  list<array{text: string, hash: string}>  $segments
     */
    private static function nextCreateIsPaid(Post $post, array $live, array $segments): bool
    {
        $pendingKey = PublishCheckpoint::xConfirmedMissingCreateKey($post->error_context);
        $next = count($live);

        if (blank($pendingKey) || ! isset($segments[$next])) {
            return false;
        }

        $parentId = data_get(Arr::last($live), 'id');

        if ($pendingKey !== self::createKey($post, $next, $segments[$next]['hash'], $parentId)) {
            return false;
        }

        return app(ChargeWallet::class)->hasStandingCharge($post->workspace->account, $pendingKey);
    }

    /**
     * A poll sends no media, so it sends no alt text either.
     *
     * @param  array{text: string, media: Collection<int, MediaItem>, poll: bool, hash: string}  $segment
     */
    private static function segmentMicros(array $segment): int
    {
        $create = self::segmentOperation($segment['text'])->priceMicros();

        if ($segment['poll']) {
            return $create;
        }

        $altTexts = $segment['media']->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))->count();

        return $create + WalletOperation::XMediaMetadataCreate->costOf($altTexts);
    }
}
