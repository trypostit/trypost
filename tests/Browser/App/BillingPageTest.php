<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Dto\Billing\ChannelPriceTier;
use App\Enums\Plan\Slug;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Stripe\ApiRequestor;

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

function billingPageOwner(bool $subscribed = true): User
{
    $user = User::factory()->create();
    $user->account->update([
        'plan_id' => Plan::query()->where('slug', Slug::Socials)->value('id'),
    ]);

    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    if ($subscribed) {
        subscribeAccount($user->account);
    }

    return $user->fresh();
}

test('a legacy plan shows its price and switches to per-channel pricing from billing', function (): void {
    config(['trypost.self_hosted' => false]);

    $owner = billingPageOwner();
    $this->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(new ChannelCharge('$0.00', '$19.00', [
        new ChannelPriceTier(from: 1, upTo: 5, price: '$19.00', flat: true, channels: 1, amount: '$19.00', unitPrice: '$3.80'),
    ]));
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->once()
        ->withArgs(fn (Account $account): bool => $account->is($owner->account))
        ->andReturnUsing(fn () => auth()->user()->account->forceFill(['plan_id' => Plan::perChannel()->id])->save() && auth()->user()->account->unsetRelation('plan'));
    $this->actingAs($owner);

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-current-plan');

    $page->assertSeeIn('@billing-current-plan-name', 'Socials')
        ->assertSeeIn('@billing-current-plan-channels', __('billing.current_plan.channels_capped', ['count' => 0, 'included' => 30]))
        ->assertSeeIn('@billing-current-plan-price', '$19')
        ->assertSeeIn('@billing-current-plan-price', '/month')
        ->assertSeeIn('@billing-current-plan-badge', 'Active')
        ->assertMissing('@billing-current-plan-status')
        ->assertMissing('@billing-current-plan-usage')
        ->assertMissing('@channel-price-breakdown')
        ->assertVisible('@settings-nav-billing')
        ->assertMissing('@settings-nav-account')
        ->assertMissing('@billing-details-form');

    $page->click('@billing-move-per-channel');
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-monthly');
    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitForGone($page, '@channel-charge-dialog');
    waitFor($page, '@channel-price-breakdown');

    $page->assertRoute('app.billing.index')
        ->assertMissing('@billing-move-per-channel')
        ->assertNoJavaScriptErrors();
});

test('self-hosted settings show neither an account nor a billing item', function (): void {
    config(['trypost.self_hosted' => true]);

    $this->actingAs(billingPageOwner());

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@settings-nav-profile');

    $page->assertMissing('@settings-nav-account')
        ->assertMissing('@settings-nav-billing')
        ->assertNoJavaScriptErrors();
});

test('the billing page explains a discount and lists every card, the default first', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling(
        $user->account,
        ['percent_off' => 50, 'amount_off' => null, 'currency' => null, 'duration' => 'repeating', 'duration_in_months' => 3],
        now()->addMonths(3)->timestamp,
        'visa',
        secondCardBrand: 'mastercard',
    );
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-card-pm_fake_second');

    $page->assertSeeIn('@billing-current-plan-price', '$19')
        ->assertSeeIn('@billing-current-plan-discount', '50% off until')
        ->assertSeeIn('@billing-card-pm_fake', 'Visa ending in 4242')
        ->assertSeeIn('@billing-card-pm_fake', 'Default')
        ->assertSeeIn('@billing-card-pm_fake_second', 'Mastercard ending in 5454')
        ->assertDontSeeIn('@billing-card-pm_fake_second', 'Default')
        ->assertMissing('@billing-card-expired-pm_fake_second')
        ->assertVisible('@billing-manage-stripe')
        ->assertNoJavaScriptErrors();

    waitForText($page, '@billing-card-pm_fake @billing-card-label', 'Visa');
    waitForText($page, '@billing-card-pm_fake_second @billing-card-label', 'Mastercard');
    waitForState($page, '@billing-card-logo-pm_fake svg', "element.getAttribute('fill') === '#1A1F71'");
    waitForState($page, '@billing-card-logo-pm_fake_second svg', "element.getAttribute('fill') === '#EB001B'");

    expect(elementsMap($page, '@billing-payment-methods > [data-testid^="billing-card-"]', 'element.dataset.testid'))
        ->toBe(['billing-card-pm_fake', 'billing-card-pm_fake_second']);
});

test('an expired card says so', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling($user->account, cardBrand: 'visa', secondCardBrand: 'mastercard', secondCardExpired: true);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-card-expired-pm_fake_second');

    $page->assertSeeIn('@billing-card-expired-pm_fake_second', 'Expired')
        ->assertMissing('@billing-card-expired-pm_fake')
        ->assertNoJavaScriptErrors();
});

test('a card shows the brand name people know, and a new brand shows its own name with the generic card', function (string $brand, string $name, string $attribute, string $value): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling($user->account, cardBrand: $brand);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitForText($page, '@billing-card-label', $name);
    waitForState($page, '@billing-card-logo-pm_fake svg', "element.getAttribute('{$attribute}') === '{$value}'");

    $page->assertNoJavaScriptErrors();
})->with([
    'American Express' => ['amex', 'American Express', 'fill', '#2E77BC'],
    'Diners Club' => ['diners', 'Diners Club', 'fill', '#004C97'],
    'Discover' => ['discover', 'Discover', 'fill', '#FF6000'],
    'JCB' => ['jcb', 'JCB', 'fill', '#0B4EA2'],
    'Link' => ['link', 'Link', 'viewBox', '0 0 26 26'],
    'UnionPay' => ['unionpay', 'UnionPay', 'stroke', 'currentColor'],
    'a new brand' => ['newbrand', 'Newbrand', 'stroke', 'currentColor'],
]);

test('the billing page shows the generic card for a brand without its own logo', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling($user->account, cardBrand: 'eftpos_au');
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitForState($page, '@billing-card-logo-pm_fake svg', "element.getAttribute('stroke') === 'currentColor'");

    $page->assertSeeIn('@billing-card-label', 'eftpos')
        ->assertMissing('@billing-current-plan-discount')
        ->assertNoJavaScriptErrors();
});

test('the payments tab lists plan and balance payments and loads more on scroll', function (): void {
    config(['trypost.self_hosted' => false, 'app.pagination.default' => 10]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling($user->account);
    $oldest = Invoice::factory()->for($user->account)->create(['paid_at' => now()->subYear()]);
    Invoice::factory()->count(10)->for($user->account)->sequence(fn ($sequence): array => ['paid_at' => now()->subDays($sequence->index + 2)])->create();
    $topUp = Invoice::factory()->for($user->account)->wallet()->create(['paid_at' => now()->subDay()]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-tab-payments');

    $page->assertMissing('@billing-payments')
        ->click('@billing-tab-payments');
    waitFor($page, "@billing-payment-{$topUp->id}");
    waitForCondition($page, "new URLSearchParams(location.search).get('tab') === 'payments'");

    $page->assertSeeIn("@billing-payment-{$topUp->id}", '$25.00')
        ->assertSeeIn("@billing-payment-description-{$topUp->id}", 'Balance top-up')
        ->assertSeeIn("@billing-payment-{$topUp->id}", 'Paid')
        ->assertAttribute("@billing-payment-invoice-{$topUp->id}", 'href', route('app.billing.invoices.show', $topUp));

    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    waitFor($page, "@billing-payment-{$oldest->id}");

    $page->assertSeeIn("@billing-payment-description-{$oldest->id}", 'Subscription renewal')
        ->assertMissing('@billing-current-plan')
        ->assertNoJavaScriptErrors();
});

test('the payments tab opens from the link and says when there are none yet', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    fakeStripeBilling($user->account);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'payments']));
    waitFor($page, '@billing-payments-empty');

    $page->assertSeeIn('@billing-payments-empty', 'No payments yet')
        ->assertMissing('@billing-payments')
        ->assertNoJavaScriptErrors();
});

test('a trial shows when it ends, with the time in the user\'s time zone', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    $user->update(['timezone' => 'America/Sao_Paulo']);
    $endsAt = now()->addDays(7)->setTime(15, 30)->utc();
    $user->account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_trial',
        'stripe_status' => 'trialing',
        'stripe_price' => 'price_123',
        'trial_ends_at' => $endsAt,
    ]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-current-plan-status');

    $page->assertSeeIn('@billing-current-plan-badge', 'Trial')
        ->assertSeeIn('@billing-current-plan-status', 'Trial until '.$endsAt->setTimezone('America/Sao_Paulo')->format('F j, Y g:i A'))
        ->assertNoJavaScriptErrors();
});

test('a trial without a card shows when it ends and offers to subscribe', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    $user->update(['timezone' => 'America/Sao_Paulo']);
    $endsAt = now()->addDays(7)->setTime(15, 30)->utc();
    $user->account->update(['trial_ends_at' => $endsAt]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-subscribe');

    $page->assertSeeIn('@billing-current-plan-name', 'Socials')
        ->assertSeeIn('@billing-current-plan-badge', 'Trial')
        ->assertSeeIn('@billing-current-plan-status', 'Trial until '.$endsAt->setTimezone('America/Sao_Paulo')->format('F j, Y g:i A'))
        ->assertVisible('@billing-current-plan-trial-icon')
        ->assertSeeIn('@billing-subscribe', 'Subscribe now')
        ->assertMissing('@billing-move-per-channel')
        ->assertMissing('@billing-manage-stripe')
        ->assertNoJavaScriptErrors();
});

test('a per-channel trial without a card waits on no price from Stripe', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    $user->account->update([
        'plan_id' => Plan::query()->where('slug', Slug::Channels)->value('id'),
        'trial_ends_at' => now()->addDays(7),
    ]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-subscribe');
    letPageRun($page, 1500);

    $page->assertSeeIn('@billing-current-plan-name', 'Monthly subscription')
        ->assertMissing('@channel-price-breakdown-loading')
        ->assertMissing('@channel-price-breakdown')
        ->assertNoJavaScriptErrors();
});

test('a trial cancelled in Stripe shows when it ends instead of the trial', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingPageOwner(subscribed: false);
    $endsAt = now()->addDays(5);
    $user->account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_trial_cancelled',
        'stripe_status' => 'trialing',
        'stripe_price' => 'price_123',
        'trial_ends_at' => $endsAt,
        'ends_at' => $endsAt,
    ]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-current-plan-status');

    $page->assertSeeIn('@billing-current-plan-badge', 'Cancelled')
        ->assertDontSeeIn('@billing-current-plan-status', 'Trial until')
        ->assertNoJavaScriptErrors();
});

test('a per-channel plan shows every tier of its Stripe price, with its total on the last line', function (): void {
    config(['trypost.self_hosted' => false]);
    $owner = billingPageOwner();
    $owner->account->update(['plan_id' => Plan::query()->where('slug', Slug::Channels)->value('id')]);
    SocialAccount::factory()->count(7)->create(['workspace_id' => $owner->current_workspace_id]);
    $this->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(new ChannelCharge('$0.00', '$25.00', [
        new ChannelPriceTier(from: 1, upTo: 5, price: '$19.00', flat: true, channels: 5, amount: '$19.00', unitPrice: '$3.80'),
        new ChannelPriceTier(from: 6, upTo: 100, price: '$3.00', flat: false, channels: 2, amount: '$6.00', unitPrice: '$3.00'),
        new ChannelPriceTier(from: 101, upTo: null, price: '$1.00', flat: false, channels: 0, amount: '$0.00', unitPrice: '$1.00'),
    ]));
    $this->actingAs($owner);

    $page = visit(route('app.billing.index'));
    waitFor($page, '@channel-price-breakdown');

    $page->assertSeeIn('@billing-current-plan-name', 'Monthly subscription')
        ->assertMissing('@billing-current-plan-price')
        ->assertMissing('@billing-current-plan-channels')
        ->assertSeeIn('@channel-price-breakdown-tier-1', __('billing.current_plan.breakdown.each', ['count' => 5, 'price' => '$3.80']))
        ->assertSeeIn('@channel-price-breakdown-tier-1', '$19.00')
        ->assertSeeIn('@channel-price-breakdown-tier-6', __('billing.current_plan.breakdown.each', ['count' => 2, 'price' => '$3.00']))
        ->assertSeeIn('@channel-price-breakdown-tier-6', '$6.00')
        ->assertSeeIn('@channel-price-breakdown-tier-101', __('billing.current_plan.breakdown.each', ['count' => 0, 'price' => '$1.00']))
        ->assertSeeIn('@channel-price-breakdown-tier-101', '$0.00')
        ->assertMissing('@billing-move-per-channel')
        ->assertSeeIn('@channel-price-breakdown-total', '$25.00')
        ->assertNoJavaScriptErrors();
});

test('a per-channel plan below its five channels shows the flat price for up to five, not a price per channel', function (): void {
    config(['trypost.self_hosted' => false]);
    $owner = billingPageOwner();
    $owner->account->update(['plan_id' => Plan::query()->where('slug', Slug::Channels)->value('id')]);
    SocialAccount::factory()->count(3)->create(['workspace_id' => $owner->current_workspace_id]);
    $this->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(new ChannelCharge('$0.00', '$19.00', [
        new ChannelPriceTier(from: 1, upTo: 5, price: '$19.00', flat: true, channels: 3, amount: '$19.00', unitPrice: '$6.33'),
        new ChannelPriceTier(from: 6, upTo: 100, price: '$3.00', flat: false, channels: 0, amount: '$0.00', unitPrice: '$3.00'),
        new ChannelPriceTier(from: 101, upTo: null, price: '$1.00', flat: false, channels: 0, amount: '$0.00', unitPrice: '$1.00'),
    ]));
    $this->actingAs($owner);

    $page = visit(route('app.billing.index'));
    waitFor($page, '@channel-price-breakdown');

    $page->assertSeeIn('@channel-price-breakdown-tier-1', __('billing.current_plan.breakdown.flat', ['size' => 5]))
        ->assertDontSeeIn('@channel-price-breakdown-tier-1', '$6.33')
        ->assertSeeIn('@channel-price-breakdown-tier-1', '$19.00')
        ->assertSeeIn('@channel-price-breakdown-total', '$19.00')
        ->assertNoJavaScriptErrors();
});
