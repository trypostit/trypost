<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\XPublishCost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReconcileXCharges
{
    private const int UNCHARGED_LOOKBACK_DAYS = 7;

    private const array CREATE_OPERATIONS = [WalletOperation::XPostCreate, WalletOperation::XPostCreateWithUrl];

    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * @return array{settled: int, refunded: int, charged: int}
     */
    public function execute(CarbonImmutable $olderThan): array
    {
        $result = ['settled' => 0, 'refunded' => 0, 'charged' => 0];

        if (! WalletBilling::applies()) {
            return $result;
        }

        WalletTransaction::query()
            ->where('type', WalletTransactionType::Charge)
            ->unsettled()
            ->where('created_at', '<', $olderThan)
            ->lazyById()
            ->each(function (WalletTransaction $charge) use (&$result): void {
                [$outcome, $xPostId] = $this->outcomeOf($charge);

                if (blank($outcome)) {
                    return;
                }

                SettleWalletCharge::dispatch($charge, $outcome, providerReference: $xPostId, unlessResent: $outcome === ChargeOutcome::Failed);
                $result[$outcome === ChargeOutcome::Succeeded ? 'settled' : 'refunded']++;
            });

        $result['charged'] = $this->chargeUnbilledSegments();

        return $result;
    }

    /**
     * A read nobody settled has no confirmed answer, so it is refunded. A write
     * reached X, so it is kept unless something proves X never acted on it: a
     * create waits while its pending marker holds it, and is refunded only
     * once confirmed missing on X (and not sent again), or when its post shows
     * it neither owns a live segment nor went unanswered (a refusal whose settlement was lost). A post deleted
     * since proves nothing, so its charge stays.
     *
     * @return array{0: ?ChargeOutcome, 1: ?string}
     */
    private function outcomeOf(WalletTransaction $charge): array
    {
        if (! $charge->operation->isWrite()) {
            return [ChargeOutcome::Failed, null];
        }

        if (! $charge->operation->isXPostCreate()) {
            return [ChargeOutcome::Succeeded, null];
        }

        $post = $this->postOf($charge);
        $segment = (int) data_get($charge->meta, 'segment');
        $liveId = transform($post, fn (Post $post): ?string => $this->liveSegmentId($post, $segment));

        if (filled($liveId) && $this->ownsLiveSegment($charge, $post, $segment, $liveId)) {
            return [ChargeOutcome::Succeeded, $liveId];
        }

        if (filled($post) && $this->heldByPendingMarker($charge, $post) && ! $this->awaitsNoResend($charge, $post)) {
            return [null, null];
        }

        if ($this->neverReachedX($charge, $post)) {
            return [ChargeOutcome::Failed, null];
        }

        return [ChargeOutcome::Succeeded, null];
    }

    /**
     * A create sent again after it was confirmed missing may have reached X the
     * second time. Without a post there is nothing to tell. With one, a charge
     * that never went unanswered and does not own a live segment was refused.
     */
    private function neverReachedX(WalletTransaction $charge, ?Post $post): bool
    {
        if ($charge->wasConfirmedMissing() && ! $charge->wasResent()) {
            return true;
        }

        if (blank($post)) {
            return false;
        }

        return data_get($charge->meta, WalletTransaction::UNCONFIRMED) !== true;
    }

    private function awaitsNoResend(WalletTransaction $charge, Post $post): bool
    {
        return $charge->wasConfirmedMissing() && ! $charge->wasResent() && $post->status === PostStatus::Failed;
    }

    private function postOf(WalletTransaction $charge): ?Post
    {
        if ($charge->chargeable_type !== (new Post)->getMorphClass()) {
            return null;
        }

        return Post::query()->find($charge->chargeable_id);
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
        $attempts = $this->createChargesOf($post)
            ->filter(fn (WalletTransaction $attempt): bool => (int) data_get($attempt->meta, 'segment') === $segment);

        $owner = $attempts->first(fn (WalletTransaction $attempt): bool => data_get($attempt->meta, 'x_post_id') === $liveId)
            ?? $attempts
                ->filter(fn (WalletTransaction $attempt): bool => abs($attempt->amount_micros) > $attempt->refundedMicros())
                ->sortBy('created_at')
                ->last();

        return $owner?->is($charge) === true;
    }

    private function heldByPendingMarker(WalletTransaction $charge, Post $post): bool
    {
        $pendingKey = data_get($post->error_context, [PublishCheckpoint::X_CREATE_PENDING, 'key']);

        if (! is_string($pendingKey) || blank($charge->idempotency_key)) {
            return false;
        }

        return filled(ChargeKey::attemptOf($charge->idempotency_key, $pendingKey));
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    private function createChargesOf(Post $post): Collection
    {
        return WalletTransaction::query()
            ->whereMorphedTo('chargeable', $post)
            ->whereIn('type', [WalletTransactionType::Charge, WalletTransactionType::Adjustment])
            ->whereIn('operation', self::CREATE_OPERATIONS)
            ->get();
    }

    /**
     * Posts published before the first X create was ever charged went out
     * before the wallet existed and are never charged.
     */
    private function chargeUnbilledSegments(): int
    {
        $firstCharge = WalletTransaction::query()
            ->where('type', WalletTransactionType::Charge)
            ->whereIn('operation', self::CREATE_OPERATIONS)
            ->min('created_at');

        if (blank($firstCharge)) {
            return 0;
        }

        $since = CarbonImmutable::parse($firstCharge)->max(now()->subDays(self::UNCHARGED_LOOKBACK_DAYS));

        return (int) Post::query()
            ->createdInTryPost()
            ->onPlatforms([Platform::X])
            ->wentOut()
            ->where('posts.published_at', '>=', $since)
            ->mayHaveUnpaidXSegments()
            ->withPaidXSegments()
            ->with('workspace.account.wallet')
            ->lazyById()
            ->filter(fn (Post $post): bool => $post->paid_x_segments <= count($post->thread_reply_ids ?? []))
            ->filter(fn (Post $post): bool => $post->paid_x_segments < count($this->textsSent($post)))
            ->sum(fn (Post $post): int => $this->chargeUnbilledSegmentsOf($post));
    }

    private function chargeUnbilledSegmentsOf(Post $post): int
    {
        $wallet = $post->workspace->account->wallet;

        if (! $wallet->exists || blank($this->unbilledSegments($post))) {
            return 0;
        }

        return DB::transaction(function () use ($post, $wallet): int {
            $lockedWallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $unbilled = $this->unbilledSegments($post);

            $unbilled->each(fn (string $text, int $segment) => $this->chargeAsAdjustment($lockedWallet, $post, $segment, XPublishCost::segmentOperation($text)));

            return $unbilled->count();
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    /**
     * @return Collection<int, string>
     */
    private function unbilledSegments(Post $post): Collection
    {
        $billed = $this->createChargesOf($post)
            ->filter(fn (WalletTransaction $charge): bool => abs($charge->amount_micros) > $charge->refundedMicros())
            ->map(fn (WalletTransaction $charge): int => (int) data_get($charge->meta, 'segment'));

        return collect($this->textsSent($post))->reject(fn (string $text, int $segment): bool => $billed->contains($segment));
    }

    private function chargeAsAdjustment(Wallet $wallet, Post $post, int $segment, WalletOperation $operation): void
    {
        $this->recordWalletEntry->execute($wallet, WalletTransactionType::Adjustment, -$operation->priceMicros(), [
            'workspace_id' => $post->workspace_id,
            'operation' => $operation,
            'unit_price_micros' => $operation->priceMicros(),
            'chargeable_type' => $post->getMorphClass(),
            'chargeable_id' => $post->id,
            'idempotency_key' => "x_post_reconciled:{$post->id}:{$segment}",
            'meta' => ['segment' => $segment, 'reconciled' => true],
        ]);
    }

    /**
     * The sanitized text of the root and of each reply that went out.
     *
     * @return list<string>
     */
    private function textsSent(Post $post): array
    {
        $replies = collect(ThreadReplies::toPublish($post))->take(count($post->thread_reply_ids ?? []))->pluck('text');

        return [(string) app(ContentSanitizer::class)->forPost($post), ...$replies->all()];
    }
}
