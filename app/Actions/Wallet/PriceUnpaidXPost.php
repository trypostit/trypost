<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Arr;

class PriceUnpaidXPost
{
    public function __construct(
        private readonly ChargeWallet $chargeWallet,
        private readonly ContentSanitizer $sanitizer,
    ) {}

    /**
     * The next segment to go out is paid already when it is the create
     * confirmed missing on X and its kept charge is the one the publisher
     * will reuse.
     */
    public function execute(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $posted = ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash'));
        $rootText = (string) $this->sanitizer->forPost($post);

        $segments = [
            [
                'text' => $rootText,
                'media' => $post->mediaItems,
                'poll' => $post->content_type === ContentType::XPoll,
                'hash' => ThreadProgress::hash($rootText, $post->mediaItems),
            ],
            ...Arr::map($replies, fn (array $reply): array => [...$reply, 'poll' => filled(data_get($reply, 'poll'))]),
        ];

        $micros = (int) collect($segments)->slice(count($posted))->sum(fn (array $segment): int => XPublishCost::segmentMicros($segment));

        if ($this->nextCreateIsPaid($post, $posted, $segments)) {
            return $micros - XPublishCost::segmentOperation(data_get($segments, [count($posted), 'text']))->priceMicros();
        }

        return $micros;
    }

    public function executeIfBilled(Post $post): ?int
    {
        if ($post->platform !== Platform::X) {
            return null;
        }

        if (! WalletBilling::isEnabled()) {
            return null;
        }

        if (! $this->canStillGoOut($post)) {
            return null;
        }

        return $this->execute($post);
    }

    private function canStillGoOut(Post $post): bool
    {
        return match ($post->status) {
            Status::Draft, Status::PendingApproval, Status::Scheduled, Status::Publishing => true,
            Status::Failed => ErrorCategory::tryFromContext($post->error_context) === ErrorCategory::InsufficientBalance,
            Status::Published => false,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $posted
     * @param  list<array{text: string, hash: string}>  $segments
     */
    private function nextCreateIsPaid(Post $post, array $posted, array $segments): bool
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

        return $this->chargeWallet->hasUnrefundedCharge($post->workspace->account, $confirmedMissingKey);
    }
}
