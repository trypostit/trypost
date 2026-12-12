<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Actions\Wallet\ChargeWallet;
use App\Dto\MediaItem;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class XPublishCost
{
    public static function segmentOperation(string $sanitizedText): Operation
    {
        if (self::sanitizer()->containsXLink($sanitizedText)) {
            return Operation::XPostCreateWithLink;
        }

        return Operation::XPostCreate;
    }

    public static function createChargeKey(Post $post, int $segment, string $hash, ?string $parentId): string
    {
        if (blank($parentId)) {
            return "x-post:{$post->id}:{$segment}:{$hash}";
        }

        return "x-post:{$post->id}:{$segment}:{$hash}:{$parentId}";
    }

    public static function reconciledChargeKey(Post $post, int $segment): string
    {
        return "x-post-reconciled:{$post->id}:{$segment}";
    }

    /**
     * The sanitized text of the root and of each reply that went out.
     *
     * @return list<string>
     */
    public static function sentTexts(Post $post): array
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
    public static function unpaidCostMicros(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $posted = ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash'));

        $segments = [
            [
                'text' => (string) self::sanitizer()->forPost($post),
                'media' => $post->mediaItems,
                'poll' => $post->content_type === ContentType::XPoll,
                'hash' => self::rootHash($post),
            ],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled(data_get($reply, 'poll'))]),
        ];

        $micros = (int) collect($segments)->slice(count($posted))->sum(fn (array $segment): int => self::segmentMicros($segment));

        if (self::nextCreateIsPaid($post, $posted, $segments)) {
            return $micros - self::segmentOperation(data_get($segments, [count($posted), 'text']))->priceMicros();
        }

        return $micros;
    }

    /**
     * @param  list<array<string, mixed>>  $posted
     * @param  list<array{text: string, hash: string}>  $segments
     */
    private static function nextCreateIsPaid(Post $post, array $posted, array $segments): bool
    {
        $confirmedMissingKey = PublishCheckpoint::xConfirmedMissingCreateKey($post->error_context);
        $next = count($posted);

        if (blank($confirmedMissingKey) || ! Arr::has($segments, $next)) {
            return false;
        }

        $parentId = data_get(Arr::last($posted), 'id');

        if ($confirmedMissingKey !== self::createChargeKey($post, $next, data_get($segments, [$next, 'hash']), $parentId)) {
            return false;
        }

        return app(ChargeWallet::class)->hasUnrefundedCharge($post->workspace->account, $confirmedMissingKey);
    }

    /**
     * A poll sends no media, so it sends no alt text either.
     *
     * @param  array{text: string, media: Collection<int, MediaItem>, poll: bool, hash: string}  $segment
     */
    private static function segmentMicros(array $segment): int
    {
        $createMicros = self::segmentOperation(data_get($segment, 'text'))->priceMicros();

        if (data_get($segment, 'poll')) {
            return $createMicros;
        }

        $altTextCount = data_get($segment, 'media')->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))->count();

        return $createMicros + Operation::XMediaMetadataCreate->costMicros($altTextCount);
    }

    private static function sanitizer(): ContentSanitizer
    {
        return app(ContentSanitizer::class);
    }
}
