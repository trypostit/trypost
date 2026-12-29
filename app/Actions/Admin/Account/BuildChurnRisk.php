<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Actions\Account\ResolveLifecycleStage;
use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Account\LifecycleStage;
use App\Enums\Admin\Account\ChurnSignal;
use App\Enums\Admin\Account\RiskLevel;
use App\Models\Account;
use App\Models\Subscription;
use App\Support\Admin\Account\AccountSummary;
use App\Support\Admin\Billing\StripePriceAmounts;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BuildChurnRisk
{
    public const int LIST_SIZE = 100;

    /** Risk reads recent behaviour: the last 30 days against the 30 before, whatever period a page shows. */
    public const int WINDOW_DAYS = 30;

    /** A signal about setting up waits this long after subscribing: a new customer is still getting started. */
    public const int SETTLING_DAYS = 7;

    private const int DROP_MIN_POSTS = 5;

    private const float DROP_SHARE = 50.0;

    private const int FAILURE_MIN_POSTS = 5;

    private const float FAILURE_RATE = 20.0;

    private const float DISCONNECTED_CHANNELS_SHARE = 50.0;

    /**
     * @return array{subscribed: int, active_subscribers: int, active_subscribers_share: float, at_risk: int, at_risk_share: float, mrr_at_risk_cents: int, levels: array<string, int>, signals: list<array{signal: string, count: int, share: float}>, accounts: list<array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string, posts: int, previous_posts: int, stage: string, last_published_at: ?string, signals: list<string>, level: ?string, mrr_cents: int}>}
     */
    public static function execute(string $timezone): array
    {
        $activity = CountAccountActivity::execute(self::window($timezone));
        $accounts = Account::query()
            ->whereHas('subscriptions', fn (Builder $subscriptions): Builder => $subscriptions->paying())
            ->with(['owner', 'plan', 'subscriptions'])
            ->withLifecycleActivity()
            ->get();

        $atRisk = $accounts
            ->map(fn (Account $account): array => self::row($account, $activity))
            ->filter(fn (array $row): bool => filled(data_get($row, 'signals')))
            ->sortBy([
                fn (array $first, array $second): int => self::score(data_get($second, 'signals')) <=> self::score(data_get($first, 'signals')),
                ['mrr_cents', 'desc'],
            ])
            ->values();
        $active = $accounts->filter(fn (Account $account): bool => $activity->sentBy($account->id) > 0)->count();

        return [
            'subscribed' => $accounts->count(),
            'active_subscribers' => $active,
            'active_subscribers_share' => Math::percentage($active, $accounts->count()),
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

    /** The last 30 calendar days in the viewer's zone, today included. */
    public static function window(string $timezone): DateRange
    {
        $today = CarbonImmutable::parse(now($timezone)->toDateString(), 'UTC');

        return new DateRange($today->subDays(self::WINDOW_DAYS - 1), $today, timezone: $timezone);
    }

    /**
     * The signals an account shows, its risk level and what it pays now.
     *
     * @return array{signals: list<string>, level: ?string, mrr_cents: int}
     */
    public static function assess(Account $account, LifecycleStage $stage, AccountActivity $activity): array
    {
        $subscription = $account->payingSubscription();
        $signals = self::signals($account, $stage, $subscription, $activity);

        return [
            'signals' => $signals,
            'level' => RiskLevel::fromScore(self::score($signals))?->value,
            'mrr_cents' => StripePriceAmounts::totalMonthlyCents(Collection::wrap($subscription)),
        ];
    }

    /** @return array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string, posts: int, previous_posts: int, stage: string, last_published_at: ?string, signals: list<string>, level: ?string, mrr_cents: int} */
    private static function row(Account $account, AccountActivity $activity): array
    {
        $stage = ResolveLifecycleStage::forAccount($account);

        return [
            ...AccountSummary::forAccount($account->id, $account),
            'posts' => $activity->sentBy($account->id),
            'previous_posts' => $activity->previousSentBy($account->id),
            'stage' => $stage->value,
            'last_published_at' => $account->last_published_at?->toIso8601String(),
            ...self::assess($account, $stage, $activity),
        ];
    }

    /** @param  list<string>  $signals */
    private static function score(array $signals): int
    {
        return collect($signals)->sum(fn (string $signal): int => ChurnSignal::from($signal)->weight());
    }

    /**
     * @param  Collection<int, array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string, posts: int, previous_posts: int, stage: string, last_published_at: ?string, signals: list<string>, level: ?string, mrr_cents: int}>  $atRisk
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

    /** @return list<string> */
    private static function signals(Account $account, LifecycleStage $stage, ?Subscription $subscription, AccountActivity $activity): array
    {
        $settled = self::customerSince($account)->lte(now()->subDays(self::SETTLING_DAYS));
        $channels = $activity->channelsOf($account->id);
        $sent = $activity->sentBy($account->id);
        $previousSent = $activity->previousSentBy($account->id);
        $failed = $activity->failedBy($account->id);

        return collect([
            ChurnSignal::Cancelling->value => $subscription?->onGracePeriod() === true,
            ChurnSignal::PastDue->value => $subscription?->pastDue() === true,
            ChurnSignal::Dormant->value => $stage === LifecycleStage::Dormant,
            ChurnSignal::PostingPaused->value => $stage === LifecycleStage::AtRisk,
            ChurnSignal::NeverPosted->value => $settled && $stage === LifecycleStage::Connected,
            ChurnSignal::NoChannels->value => $settled && blank($channels),
            ChurnSignal::ChannelsDisconnected->value => filled($channels) && Math::percentage(data_get($channels, 'disconnected'), data_get($channels, 'total')) >= self::DISCONNECTED_CHANNELS_SHARE,
            ChurnSignal::PostingDropped->value => $previousSent >= self::DROP_MIN_POSTS && Math::percentage($sent, $previousSent) <= self::DROP_SHARE,
            ChurnSignal::PostsFailing->value => $failed >= self::FAILURE_MIN_POSTS && Math::percentage($failed, $failed + $sent) >= self::FAILURE_RATE,
        ])->filter()->keys()->all();
    }

    /** Since the account's first billed subscription: a customer who resubscribes is not new again, and an abandoned checkout never made one. */
    private static function customerSince(Account $account): CarbonInterface
    {
        $first = $account->subscriptions
            ->filter(fn (Subscription $subscription): bool => $subscription->becameBillable())
            ->sortBy('created_at')
            ->first();

        if (filled($first)) {
            return $first->created_at;
        }

        return $account->created_at;
    }
}
