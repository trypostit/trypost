<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Post\ThreadSegmentToPublish;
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

    public function execute(Post $post): int
    {
        $replies = ThreadReplies::toPublish($post);
        $posted = ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash'));
        $segments = [$this->root($post), ...$replies];
        $next = count($posted);

        $micros = (int) collect($segments)->slice($next)->sum(XPublishCost::segmentMicros(...));

        if ($this->nextCreateIsPaid($post, $posted, $segments, $next)) {
            return $micros - XPublishCost::segmentOperation($segments[$next]->text)->priceMicros();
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

    private function root(Post $post): ThreadSegmentToPublish
    {
        $text = (string) $this->sanitizer->forPost($post);
        $poll = null;

        if ($post->content_type === ContentType::XPoll) {
            $poll = (array) data_get($post->meta, 'poll', []);
        }

        return new ThreadSegmentToPublish($text, $post->mediaItems, $poll, ThreadProgress::hash($text, $post->mediaItems), 0);
    }

    private function canStillGoOut(Post $post): bool
    {
        if ($post->isFailedForDailyLimit()) {
            return true;
        }

        return match ($post->status) {
            Status::Draft, Status::PendingApproval, Status::Scheduled, Status::Publishing => true,
            Status::Failed => ErrorCategory::tryFromContext($post->error_context)?->isRetryableByUser() === true,
            Status::Published => false,
        };
    }

    /**
     * The next segment to go out is paid already when it is the create
     * confirmed missing on X and its kept charge is the one the publisher
     * will reuse.
     *
     * @param  list<array<string, mixed>>  $posted
     * @param  list<ThreadSegmentToPublish>  $segments
     */
    private function nextCreateIsPaid(Post $post, array $posted, array $segments, int $next): bool
    {
        $confirmedMissingKey = PublishCheckpoint::xConfirmedMissingCreateKey($post->error_context);

        if (blank($confirmedMissingKey)) {
            return false;
        }

        if (! Arr::has($segments, $next)) {
            return false;
        }

        $parentId = data_get(Arr::last($posted), 'id');

        if ($confirmedMissingKey !== ChargeKey::forXCreate($post, $next, $segments[$next]->hash, $parentId)) {
            return false;
        }

        return $this->chargeWallet->hasUnrefundedCharge($post->workspace->account, $confirmedMissingKey);
    }
}
