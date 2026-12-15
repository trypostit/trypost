<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Post\Status as PostStatus;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Social\PublishCheckpoint;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XPublishCost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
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
            ->with(['chargeable' => fn (MorphTo $chargeable): MorphTo => $chargeable->morphWith([
                Post::class => ['walletTransactions' => fn (MorphMany $charges): MorphMany => $this->createCharges($charges)],
            ])])
            ->charges()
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
        $post = $this->postOf($charge);
        $ownedLiveId = $this->ownedLiveSegmentId($charge, $post);
        $outcome = $this->reconciledOutcome($charge, $post, $ownedLiveId);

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
    private function reconciledOutcome(WalletTransaction $charge, ?Post $post, ?string $ownedLiveId): ?ChargeOutcome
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

        if (filled($post) && $this->isHeldByPendingMarker($charge, $post) && ! $this->willNeverBeResent($charge, $post)) {
            return null;
        }

        if ($this->wasNotBilledByX($charge, $post)) {
            return ChargeOutcome::Failed;
        }

        return ChargeOutcome::Succeeded;
    }

    private function ownedLiveSegmentId(WalletTransaction $charge, ?Post $post): ?string
    {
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
        if ($charge->isConfirmedMissingNotResent()) {
            return true;
        }

        if (blank($post)) {
            return false;
        }

        return ! $charge->wentUnanswered();
    }

    private function willNeverBeResent(WalletTransaction $charge, Post $post): bool
    {
        return $charge->isConfirmedMissingNotResent() && $post->status === PostStatus::Failed;
    }

    private function liveSegmentId(Post $post, int $segment): ?string
    {
        $checkpointed = PublishCheckpoint::xCheckpointedId($post->error_context, $segment);

        if (filled($checkpointed)) {
            return $checkpointed;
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
     * The attempts are the ones loaded with the charges: a refund this run
     * records never goes to the owner, so they still name it.
     */
    private function ownsLiveSegment(WalletTransaction $charge, Post $post, int $segment, string $liveId): bool
    {
        $attempts = $post->walletTransactions->where('segment', $segment);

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

    private function createCharges(MorphMany $charges): MorphMany
    {
        return $charges
            ->xPostCreateCharges()
            ->withRefundedMicros()
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Only a segment that went through the charging path has an X create
     * charge, refunded or not: one sent before the wallet existed, or while
     * wallet billing was switched off, has none and is never charged.
     */
    private function chargeUnpaidSegments(): int
    {
        return (int) Post::query()
            ->sentToXByTryPost()
            ->where('posts.published_at', '>=', now()->subDays(self::UNPAID_LOOKBACK_DAYS))
            ->whereHas('walletTransactions', fn (Builder $charges): Builder => $charges->xPostCreateCharges())
            ->where(fn (Builder $posts): Builder => $posts
                ->whereJsonLength('posts.thread_reply_ids', '>', 0)
                ->orWhereDoesntHave('walletTransactions', fn (Builder $charges): Builder => $charges->xPostCreateCharges()->unrefunded()))
            ->withCount([
                'walletTransactions as charged_x_segments_count' => fn (Builder $charges): Builder => $charges->xPostCreateCharges()
                    ->select(DB::raw('count(distinct wallet_transactions.segment)')),
                'walletTransactions as paid_x_segments_count' => fn (Builder $charges): Builder => $charges->xPostCreateCharges()->unrefunded()
                    ->select(DB::raw('count(distinct wallet_transactions.segment)')),
            ])
            ->with('workspace.account.wallet')
            ->lazyById()
            ->filter(fn (Post $post): bool => $post->paid_x_segments_count < $post->charged_x_segments_count)
            ->sum(fn (Post $post): int => $this->chargeUnpaidSegmentsOf($post));
    }

    private function chargeUnpaidSegmentsOf(Post $post): int
    {
        return WalletLock::run($post->workspace->account->wallet->id, function (Wallet $lockedWallet) use ($post): int {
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
        $charged = $post->walletTransactions()->xPostCreateCharges()->pluck('segment');
        $paid = $post->walletTransactions()->xPostCreateCharges()->unrefunded()->pluck('segment');

        return collect(XPublishCost::sentTexts($post))
            ->filter(fn (string $text, int $segment): bool => $charged->contains($segment))
            ->reject(fn (string $text, int $segment): bool => $paid->contains($segment));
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
