<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Account\ResolveLifecycleStage;
use App\Actions\Admin\Account\BuildChurnRisk;
use App\Actions\Admin\Account\CountAccountActivity;
use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Account\LifecycleStage;
use App\Models\Account;
use App\Models\User;
use App\Support\Analytics\MetricComparison;
use App\Support\Math;
use Carbon\CarbonImmutable;

class BuildHealth
{
    public const int WINDOW_DAYS = 30;

    /**
     * The account's last 30 days in the viewer's zone, against the 30 before; null for a user without an account.
     *
     * @return array{stage: string, last_published_at: ?string, posts: array{sent: int, change: ?float, automated: int, failed: int, failure_rate: float}, channels: array{total: int, disconnected: int}, risk: array{signals: list<string>, level: ?string, mrr_cents: int}|null}|null
     */
    public static function execute(User $user, string $timezone): ?array
    {
        $account = Account::query()
            ->whereKey($user->account_id)
            ->with('subscriptions')
            ->withLifecycleActivity()
            ->first();

        if (blank($account)) {
            return null;
        }

        $today = CarbonImmutable::parse(now($timezone)->toDateString(), 'UTC');
        $activity = CountAccountActivity::execute(new DateRange($today->subDays(self::WINDOW_DAYS - 1), $today, timezone: $timezone), $account->id);
        $sent = $activity->sentBy($account->id);
        $failed = $activity->failedBy($account->id);
        $channels = $activity->channelsOf($account->id);
        $stage = ResolveLifecycleStage::forAccount($account);

        return [
            'stage' => $stage->value,
            'last_published_at' => $account->last_published_at?->toIso8601String(),
            'posts' => [
                'sent' => $sent,
                'change' => MetricComparison::change($sent, $activity->previousSentBy($account->id)),
                'automated' => $activity->automatedBy($account->id),
                'failed' => $failed,
                'failure_rate' => Math::percentage($failed, $failed + $sent),
            ],
            'channels' => [
                'total' => (int) data_get($channels, 'total', 0),
                'disconnected' => (int) data_get($channels, 'disconnected', 0),
            ],
            'risk' => self::risk($account, $stage, $activity),
        ];
    }

    /** @return array{signals: list<string>, level: ?string, mrr_cents: int}|null */
    private static function risk(Account $account, LifecycleStage $stage, AccountActivity $activity): ?array
    {
        if (blank($account->payingSubscription())) {
            return null;
        }

        return BuildChurnRisk::assess($account, $stage, $activity);
    }
}
