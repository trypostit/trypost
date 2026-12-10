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
    public static function segmentOperation(string $sanitizedText): WalletOperation
    {
        if (self::sanitizer()->containsXLink($sanitizedText)) {
            return WalletOperation::XPostCreateWithUrl;
        }

        return WalletOperation::XPostCreate;
    }

    public static function createKey(Post $post, int $segment, string $hash, ?string $parentId): string
    {
        if (blank($parentId)) {
            return "x_post:{$post->id}:{$segment}:{$hash}";
        }

        return "x_post:{$post->id}:{$segment}:{$hash}:{$parentId}";
    }

    public static function reconciledKey(Post $post, int $segment): string
    {
        return "x_post_reconciled:{$post->id}:{$segment}";
    }

    /**
     * The sanitized text of the root and of each reply that went out.
     *
     * @return list<string>
     */
    public static function textsSent(Post $post): array
    {
        $sanitizer = self::sanitizer();
        $replies = collect(ThreadReplies::of($post->meta))
            ->take($post->sentReplyCount())
            ->map(fn (array $reply): string => $sanitizer->sanitize((string) data_get($reply, 'text'), $post->platform));

        return [(string) $sanitizer->forPost($post), ...$replies->all()];
    }

    public static function rootHash(Post $post): string
    {
        return ThreadProgress::hash((string) self::sanitizer()->forPost($post), $post->mediaItems->map(fn (MediaItem $item): string => $item->id)->all());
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
            [
                'text' => (string) self::sanitizer()->forPost($post),
                'media' => $post->mediaItems,
                'poll' => $post->content_type === ContentType::XPoll,
                'hash' => self::rootHash($post),
            ],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled(data_get($reply, 'poll'))]),
        ];

        $micros = (int) collect($segments)->slice(count($live))->sum(fn (array $segment): int => self::segmentMicros($segment));

        if (self::nextCreateIsPaid($post, $live, $segments)) {
            return $micros - self::segmentOperation(data_get($segments, [count($live), 'text']))->priceMicros();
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

        if (blank($pendingKey) || ! Arr::has($segments, $next)) {
            return false;
        }

        $parentId = data_get(Arr::last($live), 'id');

        if ($pendingKey !== self::createKey($post, $next, data_get($segments, [$next, 'hash']), $parentId)) {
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
        $create = self::segmentOperation(data_get($segment, 'text'))->priceMicros();

        if (data_get($segment, 'poll')) {
            return $create;
        }

        $altTexts = data_get($segment, 'media')->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))->count();

        return $create + WalletOperation::XMediaMetadataCreate->costOf($altTexts);
    }

    private static function sanitizer(): ContentSanitizer
    {
        return app(ContentSanitizer::class);
    }
}
