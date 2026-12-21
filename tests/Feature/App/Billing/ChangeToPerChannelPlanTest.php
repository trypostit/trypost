<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Cashier\Cashier;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);

    $this->perChannel = Plan::where('slug', Slug::Channels)->firstOrFail();
    $this->perChannel->update(['stripe_monthly_price_id' => 'price_channels_monthly']);
    $this->socials = Plan::where('slug', Slug::Socials)->firstOrFail();
    $this->socials->update(['stripe_monthly_price_id' => 'price_socials_monthly']);

    $this->user = User::factory()->create();
    $this->account = $this->user->account;
    $this->account->update(['plan_id' => $this->socials->id, 'owner_id' => $this->user->id]);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->account->id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

afterEach(function () {
    Cashier::useSubscriptionModel(Subscription::class);
});

test('billing offers the per-channel plan only, without a yearly price', function () {
    subscribeAccount($this->account);

    $this->actingAs($this->user->fresh())
        ->get(route('app.billing.index'))
        ->assertInertia(fn ($page) => $page
            ->has('plans', 1)
            ->where('plans.0.slug', Slug::Channels->value)
            ->where('plans.0.has_yearly_price', false)
        );
});

test('moving a legacy account to the per-channel plan charges every channel it holds', function () {
    Cashier::useSubscriptionModel(QuantitySwapSubscription::class);
    SocialAccount::factory()->count(12)->create(['workspace_id' => $this->workspace->id]);
    subscribeAccount($this->account, ['stripe_price' => 'price_socials_monthly']);

    $this->actingAs($this->user->fresh())
        ->post(route('app.billing.change-plan'), ['plan_id' => $this->perChannel->id, 'interval' => 'monthly'])
        ->assertRedirect(route('app.billing.index'));

    expect(QuantitySwapSubscription::$swapped)->toBe([['price_channels_monthly' => ['quantity' => 12]]])
        ->and($this->account->fresh()->plan_id)->toBe($this->perChannel->id);
});

class QuantitySwapSubscription extends Subscription
{
    protected $table = 'subscriptions';

    /**
     * @var list<string|array<string, array<string, int>>>
     */
    public static array $swapped = [];

    public function getForeignKey(): string
    {
        return 'subscription_id';
    }

    public function swap(string|array $prices, array $options = []): static
    {
        self::$swapped[] = $prices;

        return $this;
    }
}
