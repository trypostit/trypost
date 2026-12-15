<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Analytics\MetricPrecision;
use App\Enums\Analytics\ObservationProvenance;
use App\Enums\SocialAccount\Platform;
use App\Models\Traits\HasProviderIdentity;
use Database\Factories\AnalyticsAccountDailySnapshotFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\JoinClause;

class AnalyticsAccountDailySnapshot extends Model
{
    /** @use HasFactory<AnalyticsAccountDailySnapshotFactory> */
    use HasFactory, HasProviderIdentity, HasUuids;

    protected $fillable = [
        'workspace_id',
        'social_account_id',
        'social_account_key',
        'network',
        'platform_user_id',
        'platform',
        'account_display_name',
        'account_username',
        'account_avatar_url',
        'date',
        'followers_count',
        'metrics',
        'provenance',
        'precision',
        'provider_observed_at',
        'collected_at',
    ];

    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
            'date' => 'immutable_date',
            'followers_count' => 'integer',
            'metrics' => 'array',
            'provenance' => ObservationProvenance::class,
            'precision' => MetricPrecision::class,
            'provider_observed_at' => 'immutable_datetime',
            'collected_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * @param  list<string>  $accountKeys
     */
    public function scopeLatestFollowers(Builder $query, array $accountKeys): Builder
    {
        $latestDates = self::query()
            ->whereIn('social_account_key', $accountKeys)
            ->whereNotNull('followers_count')
            ->select('social_account_key')
            ->selectRaw('MAX(date) as latest_date')
            ->groupBy('social_account_key');

        return $query
            ->joinSub($latestDates, 'latest', fn (JoinClause $join): JoinClause => $join
                ->on('analytics_account_daily_snapshots.social_account_key', '=', 'latest.social_account_key')
                ->on('analytics_account_daily_snapshots.date', '=', 'latest.latest_date'))
            ->select(['analytics_account_daily_snapshots.social_account_key', 'analytics_account_daily_snapshots.followers_count']);
    }

    public function scopeObservedOn(Builder $query, string $workspaceId, string $accountKey, string $date): Builder
    {
        return $query
            ->where('workspace_id', $workspaceId)
            ->where('social_account_key', $accountKey)
            ->where('date', $date)
            ->where('provenance', ObservationProvenance::Actual);
    }
}
