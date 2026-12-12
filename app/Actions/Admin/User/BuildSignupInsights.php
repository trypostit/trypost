<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Dto\Analytics\DateRange;
use App\Enums\Admin\User\SignInMethod;
use App\Enums\User\Goal;
use App\Enums\User\PreviousSoftware;
use App\Models\Account;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Billing\StripePriceAmounts;
use App\Support\Analytics\MetricComparison;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Stripe\Subscription as StripeSubscription;

class BuildSignupInsights
{
    /** Every cohort gets the same days to pay, so a recent one compares fairly with an older one. */
    public const int CONVERSION_DAYS = 14;

    private const array OWNER_COLUMNS = ['users.id', 'users.account_id', 'users.created_at', 'users.persona', 'users.goals', 'users.previous_software', 'users.referral_source', 'users.google_id', 'users.github_id', 'users.password'];

    /**
     * `sign_in_methods` holds the ways each owner can sign in now, not how
     * they signed up, so an owner may count under several.
     *
     * @return array<string, mixed>
     */
    public static function execute(DateRange $range): array
    {
        $previous = $range->previous();

        $signedUp = self::ownersSignedUp($range->startsAt(), $range->endsAt());
        $owners = $signedUp->clone()->get(self::OWNER_COLUMNS);
        $subscribed = self::subscribedAccounts($signedUp, $owners);
        $previousSignedUp = self::ownersSignedUp($previous->startsAt(), $previous->endsAt());
        $previousOwners = $previousSignedUp->clone()->get(self::OWNER_COLUMNS);
        $previousSubscribed = self::subscribedAccounts($previousSignedUp, $previousOwners);
        $answered = self::answered($owners);
        $signupsPerDay = $owners->countBy(fn (User $user): string => $range->localDate($user->created_at));
        $subscribedPerDay = $owners
            ->filter(fn (User $user): bool => $subscribed->has($user->account_id))
            ->countBy(fn (User $user): string => $range->localDate($user->created_at));

        $totals = self::totals($owners, $subscribed, self::trialingAccounts($signedUp, $subscribed));
        $before = self::totals($previousOwners, $previousSubscribed, self::trialingAccounts($previousSignedUp, $previousSubscribed));

        return [
            'conversion_days' => self::CONVERSION_DAYS,
            'totals' => $totals,
            'previous' => $before,
            'changes' => collect(['signups', 'subscribed_rate', 'new_mrr_cents', 'minutes_to_subscribe'])
                ->mapWithKeys(fn (string $metric): array => [$metric => MetricComparison::change(data_get($totals, $metric), data_get($before, $metric))])
                ->all(),
            'days' => $range->calendarDays(),
            'signups_by_day' => $range->countsPerDay($signupsPerDay),
            'subscribed_by_day' => $range->countsPerDay($subscribedPerDay),
            'funnel' => self::funnel($owners, $signedUp, $subscribed, $answered),
            'personas' => self::breakdown($owners, $subscribed, data_get($answered, 'persona'), fn (User $user): array => [$user->persona?->value], fn (string $value): string => (string) __("welcome.personas.{$value}", [], 'en')),
            'previous_software' => self::breakdown($owners, $subscribed, data_get($answered, 'previous_software'), fn (User $user): array => [$user->previous_software?->value], fn (string $value): string => PreviousSoftware::from($value)->label()),
            'goals' => self::breakdown($owners, $subscribed, data_get($answered, 'goals'), fn (User $user): array => collect($user->goals)->filter(fn (mixed $goal): bool => is_string($goal) && filled(Goal::tryFrom($goal)))->values()->all(), fn (string $value): string => (string) __("welcome.goals.{$value}", [], 'en')),
            'referral_sources' => self::breakdown($owners, $subscribed, data_get($answered, 'referral_source'), fn (User $user): array => [$user->referral_source?->value], fn (string $value): string => (string) __("referral_source.options.{$value}", [], 'en')),
            'sign_in_methods' => self::breakdown($owners, $subscribed, $owners->count(), fn (User $user): array => collect(SignInMethod::forUser($user))->map->value->all(), fn (string $value): string => SignInMethod::from($value)->label()),
            'answered' => $answered,
        ];
    }

    /**
     * @param  Collection<int, User>  $owners
     * @param  Collection<string, Subscription>  $subscribed
     * @return array{signups: int, subscribed: int, trialing: int, new_mrr_cents: int, minutes_to_subscribe: ?float, subscribed_rate: float}
     */
    private static function totals(Collection $owners, Collection $subscribed, int $trialing): array
    {
        return [
            'signups' => $owners->count(),
            'subscribed' => $subscribed->count(),
            'trialing' => $trialing,
            'new_mrr_cents' => StripePriceAmounts::totalMonthlyCents($subscribed),
            'minutes_to_subscribe' => self::medianMinutesToSubscribe($owners, $subscribed),
            'subscribed_rate' => Math::percentage($subscribed->count(), $owners->count()),
        ];
    }

    /**
     * @param  Collection<int, User>  $owners
     * @return array{persona: int, previous_software: int, goals: int, referral_source: int}
     */
    private static function answered(Collection $owners): array
    {
        return [
            'persona' => $owners->whereNotNull('persona')->count(),
            'previous_software' => $owners->whereNotNull('previous_software')->count(),
            'goals' => $owners->filter(fn (User $user): bool => filled($user->goals))->count(),
            'referral_source' => $owners->whereNotNull('referral_source')->count(),
        ];
    }

    /** @return Builder<User> */
    private static function ownersSignedUp(CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        return User::query()
            ->whereBetween('users.created_at', [$from, $until])
            ->whereIn('users.id', Account::query()->select('owner_id'));
    }

    /**
     * The first paid subscription of each owner, when it was charged within
     * CONVERSION_DAYS of signing up.
     *
     * @param  Builder<User>  $signedUp
     * @param  Collection<int, User>  $owners
     * @return Collection<string, Subscription>
     */
    private static function subscribedAccounts(Builder $signedUp, Collection $owners): Collection
    {
        $signedUpAt = $owners->pluck('created_at', 'account_id');

        return Subscription::query()
            ->billed()
            ->whereNot(fn (Builder $trial): Builder => $trial->endedInTrial())
            ->whereNot('subscriptions.stripe_status', StripeSubscription::STATUS_TRIALING)
            ->whereIn('account_id', $signedUp->clone()->select('users.account_id'))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'account_id', 'stripe_price', 'quantity', 'trial_ends_at', 'created_at'])
            ->unique('account_id')
            ->filter(fn (Subscription $subscription): bool => self::firstChargeAt($subscription)->lte($signedUpAt->get($subscription->account_id)->addDays(self::CONVERSION_DAYS)))
            ->keyBy('account_id');
    }

    /**
     * Owners in a trial who have not paid yet; one who paid before and is trialing again already counts as subscribed.
     *
     * @param  Builder<User>  $signedUp
     * @param  Collection<string, Subscription>  $subscribed
     */
    private static function trialingAccounts(Builder $signedUp, Collection $subscribed): int
    {
        return Subscription::query()
            ->billed()
            ->where('subscriptions.stripe_status', StripeSubscription::STATUS_TRIALING)
            ->whereIn('account_id', $signedUp->clone()->select('users.account_id'))
            ->distinct()
            ->pluck('account_id')
            ->reject(fn (string $accountId): bool => $subscribed->has($accountId))
            ->count();
    }

    /**
     * @param  Collection<int, User>  $owners
     * @param  Collection<string, Subscription>  $subscriptions
     */
    private static function medianMinutesToSubscribe(Collection $owners, Collection $subscriptions): ?float
    {
        $minutes = $owners
            ->filter(fn (User $user): bool => $subscriptions->has($user->account_id))
            ->map(fn (User $user): float => max(0.0, $user->created_at->diffInMinutes(self::firstChargeAt($subscriptions->get($user->account_id)))));

        if ($minutes->isEmpty()) {
            return null;
        }

        return round((float) $minutes->median(), 1);
    }

    /** A subscription that began with a trial was first charged when the trial ended. */
    private static function firstChargeAt(Subscription $subscription): CarbonInterface
    {
        if (filled($subscription->trial_ends_at)) {
            return $subscription->trial_ends_at;
        }

        return $subscription->created_at;
    }

    /**
     * @param  Collection<int, User>  $owners
     * @param  Builder<User>  $signedUp
     * @param  Collection<string, Subscription>  $subscribed
     * @param  array{persona: int, previous_software: int, goals: int, referral_source: int}  $answered
     * @return list<array{key: string, label: string, count: int, share: float, lost: float|null}>
     */
    private static function funnel(Collection $owners, Builder $signedUp, Collection $subscribed, array $answered): array
    {
        $workspaces = Workspace::query()->whereIn('account_id', $signedUp->clone()->select('users.account_id'));
        $conversionDays = self::CONVERSION_DAYS;

        $steps = [
            ['key' => 'signed_up', 'label' => 'Signed up', 'count' => $owners->count()],
            ['key' => 'persona', 'label' => 'Said who they are', 'count' => data_get($answered, 'persona')],
            ['key' => 'goals', 'label' => 'Picked their goals', 'count' => data_get($answered, 'goals')],
            ['key' => 'software', 'label' => 'Named their tool', 'count' => data_get($answered, 'previous_software')],
            ['key' => 'subscribed', 'label' => "Paid within {$conversionDays} days", 'count' => $subscribed->count()],
            ['key' => 'connected', 'label' => 'Connected a channel', 'count' => $workspaces->clone()
                ->whereHas('socialAccounts')
                ->distinct()
                ->count('account_id')],
            ['key' => 'published', 'label' => 'Sent a post', 'count' => $workspaces->clone()
                ->whereHas('posts', fn (Builder $posts): Builder => $posts->createdInTryPost()->wentOut())
                ->distinct()
                ->count('account_id')],
        ];
        $signups = data_get($steps, '0.count');

        return collect($steps)
            ->map(fn (array $step, int $index): array => [
                ...$step,
                'share' => Math::percentage(data_get($step, 'count'), $signups),
                'lost' => self::lostFrom(data_get($steps, [$index - 1, 'count']), data_get($step, 'count')),
            ])
            ->all();
    }

    /** The share of the step before that this one does not reach; a gain reads as negative, and a step after one nobody reached has none. */
    private static function lostFrom(?int $before, int $count): ?float
    {
        if (blank($before)) {
            return null;
        }

        if ($before === 0) {
            return null;
        }

        return Math::percentage($before - $count, $before);
    }

    /**
     * @param  Collection<int, User>  $owners
     * @param  Collection<string, Subscription>  $subscribed
     * @param  callable(User): list<string|null>  $answers
     * @param  callable(string): string  $label
     * @return list<array{value: string, label: string, count: int, share: float, subscribed: int, subscribed_rate: float}>
     */
    private static function breakdown(Collection $owners, Collection $subscribed, int $answered, callable $answers, callable $label): array
    {
        return $owners
            ->flatMap(fn (User $user): array => collect($answers($user))
                ->filter()
                ->map(fn (string $value): array => ['value' => $value, 'subscribed' => $subscribed->has($user->account_id)])
                ->all())
            ->groupBy('value')
            ->map(function (Collection $group, string $value) use ($answered, $label): array {
                $subscribedCount = $group->where('subscribed', true)->count();

                return [
                    'value' => $value,
                    'label' => $label($value),
                    'count' => $group->count(),
                    'share' => Math::percentage($group->count(), $answered),
                    'subscribed' => $subscribedCount,
                    'subscribed_rate' => Math::percentage($subscribedCount, $group->count()),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }
}
