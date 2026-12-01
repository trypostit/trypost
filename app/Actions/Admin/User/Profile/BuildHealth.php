<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Account\ResolveLifecycleStage;
use App\Actions\Admin\Account\BuildChurnRisk;
use App\Actions\Admin\Account\CountAccountActivity;
use App\Dto\Analytics\DateRange;
use App\Models\Account;
use App\Models\User;
use App\Support\Analytics\MetricComparison;
use App\Support\Math;
use Illuminate\Support\Arr;

class BuildHealth
{
    public const int WINDOW_DAYS = 30;

    /** @return array<string, mixed>|null */
    public static function execute(User $user): ?array
    {
        $account = Account::query()
            ->whereKey($user->account_id)
            ->with('subscriptions')
            ->withLifecycleActivity()
            ->first();

        if (blank($account)) {
            return null;
        }

        $today = now('UTC');
        $activity = CountAccountActivity::execute(new DateRange($today->subDays(self::WINDOW_DAYS - 1), $today), $account->id);
        $sent = $activity->sentBy($account->id);
        $previousSent = $activity->previousSentBy($account->id);
        $failed = $activity->failedFor($account->id);
        $channels = $activity->channelsOf($account->id);
        $stage = ResolveLifecycleStage::execute($account, $account->last_published_at, (bool) $account->has_social_account);
        $risk = null;

        if (filled(BuildChurnRisk::payingSubscription($account))) {
            $risk = Arr::except(BuildChurnRisk::assess($account, $stage, $channels, $sent, $previousSent, $failed), 'score');
        }

        return [
            'stage' => $stage->value,
            'last_posted_at' => $account->last_published_at?->toIso8601String(),
            'posts' => [
                'sent' => $sent,
                'change' => MetricComparison::change($sent, $previousSent),
                'automated' => $activity->automatedBy($account->id),
                'failed' => $failed,
                'failure_rate' => Math::percentage($failed, $failed + $sent),
            ],
            'channels' => [
                'total' => (int) data_get($channels, 'total', 0),
                'broken' => (int) data_get($channels, 'broken', 0),
            ],
            'risk' => $risk,
        ];
    }
}
