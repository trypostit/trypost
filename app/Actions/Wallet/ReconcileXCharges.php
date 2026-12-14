<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XPublishCost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReconcileXCharges
{
    private const int GRACE_MINUTES = 60;

    private const int UNPAID_LOOKBACK_DAYS = 7;

    public function __construct(
        private RecordWalletEntry $recordWalletEntry,
        private SettleWalletCharge $settleWalletCharge,
    ) {}

    /**
     * @return array{settled: int, refunded: int, charged: int}
     */
    public function execute(): array
    {
        $result = ['settled' => 0, 'refunded' => 0, 'charged' => 0];

        WalletTransaction::query()
            ->with('chargeable')
            ->where('type', TransactionType::Charge)
            ->unsettled()
            ->where('created_at', '<', now()->subMinutes(self::GRACE_MINUTES))
            ->lazyById()
            ->each(function (WalletTransaction $charge) use (&$result): void {
                $outcome = rescue(fn (): ?ChargeOutcome => $this->settle($charge), report: true);

                if (filled($outcome)) {
                    $result[$outcome === ChargeOutcome::Succeeded ? 'settled' : 'refunded']++;
                }
            });

        $result['charged'] = $this->chargeUnpaidSegments();

        return $result;
    }

    private function settle(WalletTransaction $charge): ?ChargeOutcome
    {
        $ownedLiveId = $this->ownedLiveSegmentId($charge);
        $outcome = $this->reconciledOutcome($charge, $ownedLiveId);

        if (blank($outcome)) {
            return null;
        }

        if (! $this->settleWalletCharge->execute($charge, $outcome, xPostId: $ownedLiveId, skipsIfResent: $outcome === ChargeOutcome::Failed)) {
            return null;
        }

        return $outcome;
    }

    /**
     * Null while the charge must wait. A post deleted since proves nothing,
     * so its charge stays.
     */
    private function reconciledOutcome(WalletTransaction $charge, ?string $ownedLiveId): ?ChargeOutcome
    {
        if (! $charge->operation->isWrite()) {
            return ChargeOutcome::Failed;
        }

        if (! $charge->operation->isXPostCreate()) {
            return ChargeOutcome::Succeeded;
        }

        if (filled($ownedLiveId)) {
            return ChargeOutcome::Succeeded;
        }

        $post = $this->postOf($charge);

        if (filled($post) && $this->isHeldByPendingMarker($charge, $post) && ! $this->willNeverBeResent($charge, $post)) {
            return null;
        }

        if ($this->wasNotBilledByX($charge, $post)) {
            return ChargeOutcome::Failed;
        }

        return ChargeOutcome::Succeeded;
    }

    private function ownedLiveSegmentId(WalletTransaction $charge): ?string
    {
        $post = $this->postOf($charge);

        if (blank($post) || ! $charge->operation->isXPostCreate()) {
            return null;
        }

        $segment = (int) $charge->segment;
        $liveId = $this->liveSegmentId($post, $segment);

        if (blank($liveId) || ! $this->ownsLiveSegment($charge, $post, $segment, $liveId)) {
            return null;
        }

        return $liveId;
    }

    private function postOf(WalletTransaction $charge): ?Post
    {
        if ($charge->chargeable instanceof Post) {
            return $charge->chargeable;
        }

        return null;
    }

    /**
     * A create sent again after it was confirmed missing may have reached X the
     * second time. Without a post there is nothing to tell. With one, a charge
     * that never went unanswered and does not own a live segment was refused.
     */
    private function wasNotBilledByX(WalletTransaction $charge, ?Post $post): bool
    {
        if ($charge->wasConfirmedMissing() && ! $charge->wasResent()) {
            return true;
        }

        if (blank($post)) {
            return false;
        }

        return ! $charge->wentUnanswered();
    }

    private function willNeverBeResent(WalletTransaction $charge, Post $post): bool
    {
        return $charge->wasConfirmedMissing() && ! $charge->wasResent() && $post->status === PostStatus::Failed;
    }

    private function liveSegmentId(Post $post, int $segment): ?string
    {
        $checkpointed = data_get($post->error_context, [ThreadProgress::KEY, $segment, 'id']);

        if (filled($checkpointed)) {
            return (string) $checkpointed;
        }

        if ($post->publish_status?->wentOut() !== true) {
            return null;
        }

        if ($segment === 0) {
            return $post->platform_post_id;
        }

        return data_get($post->thread_reply_ids, $segment - 1);
    }

    /**
     * Each attempt of a segment is a charge of its own; the live segment
     * belongs to the charge that recorded its X id, else to its latest
     * charge still holding money. Earlier attempts were never sent again.
     */
    private function ownsLiveSegment(WalletTransaction $charge, Post $post, int $segment, string $liveId): bool
    {
        $attempts = $this->createChargesOf($post, $segment);

        $owner = $attempts->firstWhere('x_post_id', $liveId)
            ?? $attempts
                ->filter(fn (WalletTransaction $attempt): bool => $attempt->hasUnrefundedAmount())
                ->last();

        return $owner?->is($charge) === true;
    }

    private function isHeldByPendingMarker(WalletTransaction $charge, Post $post): bool
    {
        $pendingKey = data_get($post->error_context, [PublishCheckpoint::X_CREATE_PENDING, 'key']);

        if (blank($pendingKey)) {
            return false;
        }

        return $charge->idempotency_key === $pendingKey;
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    private function createChargesOf(Post $post, ?int $segment = null): Collection
    {
        return $post->walletTransactions()
            ->xPostCreateCharges()
            ->withSum('refunds as refunded_micros', 'amount_micros')
            ->when(filled($segment), fn (Builder $charges): Builder => $charges->where('segment', $segment))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Posts published before the first X create was ever charged went out
     * before the wallet existed and are never charged.
     */
    private function chargeUnpaidSegments(): int
    {
        $firstCharge = WalletTransaction::query()
            ->where('type', TransactionType::Charge)
            ->whereIn('operation', Operation::xPostCreates())
            ->min('created_at');

        if (blank($firstCharge)) {
            return 0;
        }

        $since = CarbonImmutable::parse($firstCharge)->max(now()->subDays(self::UNPAID_LOOKBACK_DAYS));

        return (int) Post::query()
            ->createdInTryPost()
            ->onPlatforms([Platform::X])
            ->wentOut()
            ->where('posts.published_at', '>=', $since)
            ->where(fn (Builder $posts): Builder => $posts
                ->whereJsonLength('posts.thread_reply_ids', '>', 0)
                ->orWhereDoesntHave('walletTransactions', fn (Builder $charges): Builder => $this->paidXCreates($charges)))
            ->withCount(['walletTransactions as paid_x_segments_count' => fn (Builder $charges): Builder => $this->paidXCreates($charges)
                ->select(DB::raw('count(distinct wallet_transactions.segment)'))])
            ->with('workspace.account.wallet')
            ->lazyById()
            ->filter(fn (Post $post): bool => $post->paid_x_segments_count <= $post->sentReplyCount())
            ->sum(fn (Post $post): int => $this->chargeUnpaidSegmentsOf($post));
    }

    private function paidXCreates(Builder $charges): Builder
    {
        return $charges->xPostCreateCharges()->whereDoesntHave('refunds');
    }

    private function chargeUnpaidSegmentsOf(Post $post): int
    {
        $wallet = $post->workspace->account->wallet;

        if (blank($this->unpaidSegments($post))) {
            return 0;
        }

        return WalletLock::run($wallet->id, function (Wallet $lockedWallet) use ($post): int {
            $unpaid = $this->unpaidSegments($post);

            $unpaid->each(fn (string $text, int $segment) => $this->chargeAsAdjustment($lockedWallet, $post, $segment, XPublishCost::segmentOperation($text)));

            return $unpaid->count();
        });
    }

    /**
     * @return Collection<int, string>
     */
    private function unpaidSegments(Post $post): Collection
    {
        $paid = $this->createChargesOf($post)
            ->filter(fn (WalletTransaction $charge): bool => $charge->hasUnrefundedAmount())
            ->pluck('segment');

        return collect(XPublishCost::sentTexts($post))->reject(fn (string $text, int $segment): bool => $paid->contains($segment));
    }

    private function chargeAsAdjustment(Wallet $wallet, Post $post, int $segment, Operation $operation): void
    {
        $this->recordWalletEntry->execute($wallet, TransactionType::Adjustment, -$operation->priceMicros(), [
            'workspace_id' => $post->workspace_id,
            'operation' => $operation,
            'unit_price_micros' => $operation->priceMicros(),
            'chargeable_type' => $post->getMorphClass(),
            'chargeable_id' => $post->id,
            'idempotency_key' => ChargeKey::forXReconciled($post, $segment),
            'segment' => $segment,
            'meta' => ['reconciled' => true],
        ]);
    }
}
