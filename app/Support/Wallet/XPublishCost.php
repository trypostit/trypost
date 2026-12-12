<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Actions\Wallet\ChargeWallet;
use App\Dto\MediaItem;
use App\Enums\Post\Status;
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
    public const string TOOL_DESCRIPTION = 'On TryPost Cloud an X (Twitter) post is paid from the account\'s balance when it goes out. To check it before sending, save it as a draft, read x_cost (US dollars) from preview-post-tool and compare it with get-balance-tool (workspace admins). An X post the balance does not cover fails, and is sent again from the TryPost app once the balance is topped up.';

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

    public static function rootHash(Post $post, ?string $sanitizedRoot = null): string
    {
        return ThreadProgress::hash($sanitizedRoot ?? (string) self::sanitizer()->forPost($post), $post->mediaItems->map(fn (MediaItem $item): string => $item->id)->all());
    }

    public static function unpaidCostMicrosOrNull(Post $post): ?int
    {
        if ($post->platform !== Platform::X) {
            return null;
        }

        if (! WalletBilling::isEnabled()) {
            return null;
        }

        if (! self::canStillGoOut($post)) {
            return null;
        }

        return self::unpaidCostMicros($post);
    }

    private static function canStillGoOut(Post $post): bool
    {
        return match ($post->status) {
            Status::Draft, Status::PendingApproval, Status::Scheduled, Status::Publishing => true,
            Status::Failed => $post->failedForBalance(),
            Status::Published => false,
        };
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

        $rootText = (string) self::sanitizer()->forPost($post);

        $segments = [
            [
                'text' => $rootText,
                'media' => $post->mediaItems,
                'poll' => $post->content_type === ContentType::XPoll,
                'hash' => self::rootHash($post, $rootText),
            ],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled(data_get($reply, 'poll'))]),
        ];

        $mediaWithAltText = PublishCheckpoint::xMediaItemsWithAltText($post->error_context);
        $micros = (int) collect($segments)->slice(count($posted))->sum(fn (array $segment): int => self::segmentMicros($segment, $mediaWithAltText));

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

        if (blank($confirmedMissingKey)) {
            return false;
        }

        if (! Arr::has($segments, $next)) {
            return false;
        }

        $parentId = data_get(Arr::last($posted), 'id');

        if ($confirmedMissingKey !== ChargeKey::forXCreate($post, $next, data_get($segments, [$next, 'hash']), $parentId)) {
            return false;
        }

        return app(ChargeWallet::class)->hasUnrefundedCharge($post->workspace->account, $confirmedMissingKey);
    }

    /**
     * A poll sends no media, so it sends no alt text either.
     *
     * @param  array{text: string, media: Collection<int, MediaItem>, poll: bool, hash: string}  $segment
     * @param  list<string>  $mediaWithAltText
     */
    private static function segmentMicros(array $segment, array $mediaWithAltText): int
    {
        $createMicros = self::segmentOperation(data_get($segment, 'text'))->priceMicros();

        if (data_get($segment, 'poll')) {
            return $createMicros;
        }

        $altTextCount = data_get($segment, 'media')
            ->filter(fn (MediaItem $item): bool => $item->isImage() && filled($item->altTextFor(Platform::X)))
            ->reject(fn (MediaItem $item): bool => collect($mediaWithAltText)->containsStrict((string) $item->id))
            ->count();

        return $createMicros + Operation::XMediaMetadataCreate->costMicros($altTextCount);
    }

    private static function sanitizer(): ContentSanitizer
    {
        return app(ContentSanitizer::class);
    }
}
