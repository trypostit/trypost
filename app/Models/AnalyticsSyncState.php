<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\Traits\HasProviderIdentity;
use Database\Factories\AnalyticsSyncStateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

class AnalyticsSyncState extends Model
{
    /** @use HasFactory<AnalyticsSyncStateFactory> */
    use HasFactory, HasProviderIdentity, HasUuids;

    public const string PRIOR_CHECKPOINT_UNAVAILABLE = 'prior_checkpoint_unavailable';

    public const string X_BACKFILL_LIMIT_REACHED = 'x_backfill_limit';

    private const array FINAL_PARTIAL_REASONS = [
        self::PRIOR_CHECKPOINT_UNAVAILABLE,
        self::X_BACKFILL_LIMIT_REACHED,
    ];

    protected $fillable = [
        'social_account_id',
        'workspace_id',
        'network',
        'platform_user_id',
        'identity_key',
        'collector',
        'status',
        'checkpoint',
        'target_since',
        'oldest_reached_at',
        'high_watermark_at',
        'last_success_at',
        'last_error_category',
    ];

    protected function casts(): array
    {
        return [
            'collector' => SyncCollector::class,
            'status' => SyncStatus::class,
            'checkpoint' => 'array',
            'target_since' => 'immutable_datetime',
            'oldest_reached_at' => 'immutable_datetime',
            'high_watermark_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
        ];
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function resolvedNetwork(): ?string
    {
        return $this->network ?? $this->socialAccount?->platform->network();
    }

    public function isXBackfill(): bool
    {
        if ($this->collector !== SyncCollector::PublicationBackfill) {
            return false;
        }

        return $this->resolvedNetwork() === Platform::X->network();
    }

    /**
     * A reserved page counts as read: X may have billed it even when the worker
     * never saw the answer. With the wallet on, that read was refunded, so it
     * does not count.
     */
    public function chargedBackfillReads(): int
    {
        $reads = (int) data_get($this->checkpoint, 'read_count', data_get($this->checkpoint, 'seen_count', 0));

        if ($this->socialAccount?->billsXReads()) {
            return $reads;
        }

        return $reads + (int) data_get($this->checkpoint, 'reserved_reads', 0);
    }

    /** @return array{read_count: int, discovery_floor_at?: string, published_before?: string} */
    public function xBackfillCheckpoint(): array
    {
        return [
            'read_count' => $this->chargedBackfillReads(),
            ...Arr::only(Arr::wrap($this->checkpoint), ['discovery_floor_at', 'published_before']),
        ];
    }

    public function scopeForCollector(Builder $query, SyncCollector $collector): Builder
    {
        return $query->where('collector', $collector);
    }

    public function scopeForIdentity(Builder $query, SocialAccount $account): Builder
    {
        return $query->where(self::identityFor($account));
    }

    /** @return array{workspace_id: string, network: string, platform_user_id: string, identity_key: string} */
    public static function identityFor(SocialAccount $account): array
    {
        $identity = self::providerIdentityFor($account);

        return [
            ...$identity,
            'identity_key' => hash('sha256', json_encode(array_values($identity), JSON_THROW_ON_ERROR)),
        ];
    }

    public function scopeLegacyLimitedBackfill(Builder $query): Builder
    {
        return $query->forCollector(SyncCollector::PublicationBackfill)
            ->where('status', SyncStatus::ProviderLimited)
            ->where('last_error_category', 'provider_limited')
            ->whereNull('checkpoint->had_provider_limit')
            ->where(fn (Builder $grant): Builder => $grant
                ->whereNull('checkpoint->missing_history_grant')
                ->orWhere('checkpoint->missing_history_grant', true));
    }

    public function scopePendingOrRunning(Builder $query): Builder
    {
        return $query->whereIn('status', [SyncStatus::Pending, SyncStatus::Running]);
    }

    public function scopeTerminal(Builder $query): Builder
    {
        return $query->whereIn('status', [
            SyncStatus::Complete,
            SyncStatus::Partial,
            SyncStatus::ProviderLimited,
            SyncStatus::Failed,
        ]);
    }

    /** A failed backfill, or a partial one stopped by an error, is terminal but runs again. */
    public function isFinishedForGood(): bool
    {
        if ($this->status === SyncStatus::Partial) {
            return collect(self::FINAL_PARTIAL_REASONS)->containsStrict($this->last_error_category);
        }

        return in_array($this->status, [SyncStatus::Complete, SyncStatus::ProviderLimited], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            SyncStatus::Complete,
            SyncStatus::Partial,
            SyncStatus::ProviderLimited,
            SyncStatus::Failed,
        ], true);
    }
}
