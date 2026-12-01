<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Actions\Account\ResolveLifecycleStage;
use App\Dto\Admin\Account\AccountActivity;
use App\Enums\Account\LifecycleStage;
use App\Enums\Admin\Account\ChurnSignal;
use App\Enums\Admin\Account\RiskLevel;
use App\Models\Account;
use App\Models\Subscription;
use App\Support\Admin\Account\AccountSummary;
use App\Support\Admin\Billing\StripePriceAmounts;
use App\Support\Math;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Stripe\Subscription as StripeSubscription;

class BuildChurnRisk
{
    public const int LIST_SIZE = 100;

    /** A signal about setting up waits this long after subscribing: a new customer is still getting started. */
    public const int SETTLING_DAYS = 7;

    private const int DROP_MIN_POSTS = 5;

    private const float DROP_SHARE = 50.0;

    private const int FAILURE_MIN_POSTS = 5;

    private const float FAILURE_RATE = 20.0;

    private const float BROKEN_CHANNELS_SHARE = 50.0;

    /** @return array<string, mixed> */
    public static function execute(AccountActivity $activity): array
    {
        $accounts = Account::query()
            ->whereHas('subscriptions', fn (Builder $subscriptions): Builder => $subscriptions->paying())
            ->with(['owner', 'plan', 'subscriptions'])
            ->withLifecycleActivity()
            ->get();

        $atRisk = $accounts
            ->map(fn (Account $account): array => self::row($account, $activity))
            ->filter(fn (array $row): bool => filled(data_get($row, 'signals')))
            ->sortByDesc(fn (array $row): array => [data_get($row, 'score'), data_get($row, 'mrr_cents')])
            ->map(fn (array $row): array => Arr::except($row, 'score'))
            ->values();
        $active = $accounts->filter(fn (Account $account): bool => $activity->sentBy($account->id) > 0)->count();

        return [
            'base' => $accounts->count(),
            'active' => $active,
            'active_share' => Math::percentage($active, $accounts->count()),
            'at_risk' => $atRisk->count(),
            'at_risk_share' => Math::percentage($atRisk->count(), $accounts->count()),
            'mrr_at_risk_cents' => $atRisk->sum('mrr_cents'),
            'levels' => collect(RiskLevel::cases())
                ->mapWithKeys(fn (RiskLevel $level): array => [$level->value => $atRisk->where('level', $level->value)->count()])
                ->all(),
            'signals' => self::signalRows($atRisk),
            'accounts' => $atRisk->take(self::LIST_SIZE)->all(),
        ];
    }

    /**
     * @param  array{total: int, broken: int}|null  $channels
     * @return array{signals: list<string>, score: int, level: ?string, mrr_cents: int}
     */
    public static function assess(Account $account, LifecycleStage $stage, ?array $channels, int $sent, int $previousSent, int $failed): array
    {
        $subscription = self::payingSubscription($account);
        $signals = collect(self::signals($account, $stage, $subscription, $channels, $sent, $previousSent, $failed));
        $score = $signals->sum(fn (ChurnSignal $signal): int => $signal->weight());

        return [
            'signals' => $signals->map(fn (ChurnSignal $signal): string => $signal->value)->all(),
            'score' => $score,
            'level' => RiskLevel::fromScore($score)?->value,
            'mrr_cents' => StripePriceAmounts::totalMonthlyCents(Collection::wrap($subscription)),
        ];
    }

    public static function payingSubscription(Account $account): ?Subscription
    {
        return $account->subscriptions->first(fn (Subscription $subscription): bool => $subscription->isPaying());
    }

    /** @return array<string, mixed> */
    private static function row(Account $account, AccountActivity $activity): array
    {
        $stage = ResolveLifecycleStage::execute($account, $account->last_published_at, (bool) $account->has_social_account);
        $sent = $activity->sentBy($account->id);
        $previousSent = $activity->previousSentBy($account->id);

        return [
            ...AccountSummary::of($account->id, $account),
            'posts' => $sent,
            'previous_posts' => $previousSent,
            'stage' => $stage->value,
            'last_posted_at' => $account->last_published_at?->toIso8601String(),
            ...self::assess($account, $stage, $activity->channelsOf($account->id), $sent, $previousSent, $activity->failedFor($account->id)),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $atRisk
     * @return list<array{signal: string, count: int, share: float}>
     */
    private static function signalRows(Collection $atRisk): array
    {
        return $atRisk
            ->flatMap(fn (array $row): array => data_get($row, 'signals'))
            ->countBy()
            ->sortDesc()
            ->map(fn (int $count, string $signal): array => [
                'signal' => $signal,
                'count' => $count,
                'share' => Math::percentage($count, $atRisk->count()),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{total: int, broken: int}|null  $channels
     * @return list<ChurnSignal>
     */
    private static function signals(Account $account, LifecycleStage $stage, ?Subscription $subscription, ?array $channels, int $sent, int $previousSent, int $failed): array
    {
        $signals = [];
        $settled = self::customerSince($account, $subscription)->lte(now()->subDays(self::SETTLING_DAYS));

        if (filled($subscription?->ends_at)) {
            $signals[] = ChurnSignal::Cancelling;
        }

        if ($subscription?->stripe_status === StripeSubscription::STATUS_PAST_DUE) {
            $signals[] = ChurnSignal::PastDue;
        }

        if ($stage === LifecycleStage::Dormant) {
            $signals[] = ChurnSignal::Dormant;
        }

        if ($stage === LifecycleStage::AtRisk) {
            $signals[] = ChurnSignal::AtRisk;
        }

        if ($settled && $stage === LifecycleStage::Connected) {
            $signals[] = ChurnSignal::NeverPosted;
        }

        if ($settled && blank($channels)) {
            $signals[] = ChurnSignal::NoChannels;
        }

        if (filled($channels) && Math::percentage(data_get($channels, 'broken'), data_get($channels, 'total')) >= self::BROKEN_CHANNELS_SHARE) {
            $signals[] = ChurnSignal::ChannelsBroken;
        }

        if ($previousSent >= self::DROP_MIN_POSTS && Math::percentage($sent, $previousSent) <= self::DROP_SHARE) {
            $signals[] = ChurnSignal::PostingDropped;
        }

        if ($failed >= self::FAILURE_MIN_POSTS && Math::percentage($failed, $failed + $sent) >= self::FAILURE_RATE) {
            $signals[] = ChurnSignal::Failing;
        }

        return $signals;
    }

    private static function customerSince(Account $account, ?Subscription $subscription): CarbonInterface
    {
        if (filled($subscription)) {
            return $subscription->created_at;
        }

        return $account->created_at;
    }
}
