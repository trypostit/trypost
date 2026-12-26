<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Subscription;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->now = CarbonImmutable::now('UTC')->startOfMinute();
    $this->travelTo($this->now);
});

test('billed keeps the account subscriptions that ever billed', function (): void {
    $account = Account::factory()->create();
    $active = subscribeAccount($account);
    $canceled = subscribeAccount($account, ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    subscribeAccount($account, ['stripe_status' => 'incomplete']);
    subscribeAccount($account, ['stripe_status' => 'incomplete_expired']);
    subscribeAccount($account, ['type' => 'legacy']);

    expect(Subscription::query()->billed()->pluck('id')->all())->toEqualCanonicalizing([$active->id, $canceled->id])
        ->and(Subscription::query()->get()->filter(fn (Subscription $subscription): bool => $subscription->type === Account::SUBSCRIPTION_NAME && $subscription->becameBillable())->pluck('id')->all())
        ->toEqualCanonicalizing([$active->id, $canceled->id]);
});

test('live keeps the subscriptions without an end or with one still to come', function (): void {
    $account = Account::factory()->create();
    $open = subscribeAccount($account);
    $cancelling = subscribeAccount($account, ['ends_at' => $this->now->addDay()]);
    subscribeAccount($account, ['stripe_status' => 'canceled', 'ends_at' => $this->now->subSecond()]);
    subscribeAccount($account, ['stripe_status' => 'canceled', 'ends_at' => $this->now]);

    expect(Subscription::query()->live()->pluck('id')->all())->toEqualCanonicalizing([$open->id, $cancelling->id]);
});

test('isPaying reads only a live active or past due account subscription', function (): void {
    $account = Account::factory()->create();
    $active = subscribeAccount($account);
    $pastDue = subscribeAccount($account, ['stripe_status' => 'past_due', 'ends_at' => $this->now->addDay()]);
    subscribeAccount($account, ['stripe_status' => 'trialing']);
    subscribeAccount($account, ['ends_at' => $this->now->subDay()]);
    subscribeAccount($account, ['type' => 'legacy']);

    expect(Subscription::query()->get()->filter->isPaying()->pluck('id')->all())->toEqualCanonicalizing([$active->id, $pastDue->id]);
});

test('a subscription is alive from its start until its end', function (): void {
    $subscription = subscribeAccount(Account::factory()->create(), ['ends_at' => $this->now->addDays(10), 'created_at' => $this->now->subDays(10)]);

    expect($subscription->isAliveAt($this->now->subDays(11)))->toBeFalse()
        ->and($subscription->isAliveAt($this->now->subDays(10)))->toBeTrue()
        ->and($subscription->isAliveAt($this->now->addDays(10)->subSecond()))->toBeTrue()
        ->and($subscription->isAliveAt($this->now->addDays(10)))->toBeFalse()
        ->and($subscription->hasEndedAsOf($this->now->addDays(10)->subSecond()))->toBeFalse()
        ->and($subscription->hasEndedAsOf($this->now->addDays(10)))->toBeTrue();
});

test('a subscription without an end never ends', function (): void {
    $subscription = subscribeAccount(Account::factory()->create());

    expect($subscription->hasEndedAsOf($this->now->addYears(5)))->toBeFalse()
        ->and($subscription->isAliveAt($this->now->addYears(5)))->toBeTrue();
});

test('endedInTrial keeps a trial that ended before its first charge only', function (): void {
    $account = Account::factory()->create();
    $abandoned = subscribeAccount($account, ['trial_ends_at' => $this->now->addDays(3), 'ends_at' => $this->now->subDay()]);
    subscribeAccount($account, ['trial_ends_at' => $this->now->subDays(10), 'ends_at' => $this->now->subDay()]);
    subscribeAccount($account, ['trial_ends_at' => $this->now->addDays(3)]);
    subscribeAccount($account, ['ends_at' => $this->now->subDay()]);

    expect(Subscription::query()->endedInTrial()->pluck('id')->all())->toBe([$abandoned->id]);
});
