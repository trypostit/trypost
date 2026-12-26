<?php

declare(strict_types=1);

use App\Actions\Admin\User\BuildSignupInsights;
use App\Dto\Analytics\DateRange;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;

beforeEach(function (): void {
    $this->now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($this->now->subDays(30));
    $this->admin = admin();
    $this->travelTo($this->now);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

function adminSignup(array $answers = []): User
{
    return User::factory()->create(['persona' => null, 'goals' => null, 'previous_software' => null, ...$answers]);
}

test('follows the owners who signed up through Welcome, a subscription, a channel and a post', function (): void {
    $paid = adminSignup(['persona' => 'agency', 'goals' => ['save_time'], 'previous_software' => 'buffer', 'google_id' => 'g-1', 'password' => null]);
    subscribeAccount($paid->account, ['created_at' => $paid->created_at->addMinutes(4)]);
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $workspace = Workspace::factory()->create(['user_id' => $paid->id, 'account_id' => $paid->account_id]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::X]);
    Post::factory()->forAccount($channel)->published()->create(['user_id' => $paid->id]);

    adminSignup(['persona' => 'agency', 'goals' => ['save_time', 'use_mcp'], 'previous_software' => 'none']);
    adminSignup(['persona' => 'creator']);

    $member = adminSignup(['persona' => 'creator']);
    $member->account->forceFill(['owner_id' => $paid->id])->save();
    $member->forceFill(['account_id' => $paid->account_id])->save();

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));
    $funnel = collect($insights['funnel'])->pluck('count', 'key');
    $personas = collect($insights['personas'])->keyBy('value');

    expect($insights['totals'])->toMatchArray(['signups' => 3, 'subscribed' => 1, 'subscribed_rate' => Math::percentage(1, 3), 'new_mrr_cents' => 1900, 'minutes_to_subscribe' => 4.0])
        ->and($funnel->all())->toMatchArray(['signed_up' => 3, 'persona' => 3, 'goals' => 2, 'software' => 2, 'subscribed' => 1, 'connected' => 1, 'published' => 1])
        ->and(collect($insights['funnel'])->map(fn (array $step): array => [$step['key'], $step['share'], $step['lost']])->all())->toEqual([
            ['signed_up', 100.0, null],
            ['persona', 100.0, 0.0],
            ['goals', Math::percentage(2, 3), Math::percentage(1, 3)],
            ['software', Math::percentage(2, 3), 0.0],
            ['subscribed', Math::percentage(1, 3), 50.0],
            ['connected', Math::percentage(1, 3), 0.0],
            ['published', Math::percentage(1, 3), 0.0],
        ])
        ->and($personas['agency'])->toMatchArray(['count' => 2, 'share' => Math::percentage(2, 3), 'subscribed' => 1, 'subscribed_rate' => 50.0])
        ->and(collect($insights['goals'])->pluck('count', 'value')->all())->toMatchArray(['save_time' => 2, 'use_mcp' => 1])
        ->and(collect($insights['previous_software'])->firstWhere('value', 'none')['label'])->toBe('None yet')
        ->and(collect($insights['sign_in_methods'])->pluck('count', 'value')->all())->toEqual(['google' => 1, 'email' => 2]);
});

test('counts a signup on the day it happened in the viewer\'s zone', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $today = $this->now->startOfDay();
    $this->travelTo($today->addHour());
    $owner = adminSignup();
    subscribeAccount($owner->account, ['created_at' => $owner->created_at]);
    $this->travelTo($this->now);

    $saoPaulo = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'));
    $utc = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($saoPaulo['signups_by_day'])->toBe([1, 0])
        ->and($saoPaulo['subscribed_by_day'])->toBe([1, 0])
        ->and($utc['signups_by_day'])->toBe([0, 1])
        ->and($utc['subscribed_by_day'])->toBe([0, 1]);
});

test('the insights page shows the signup funnel', function (): void {
    $this->actingAs($this->admin)
        ->get(route('admin.billing.insights.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/billing/insights/Index')->has('insights.funnel', 7));
});

test('a checkout that never billed does not count as subscribed', function (string $status): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $owner = adminSignup();
    subscribeAccount($owner->account, ['stripe_status' => $status]);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals'])->toMatchArray(['signups' => 1, 'subscribed' => 0, 'new_mrr_cents' => 0, 'minutes_to_subscribe' => null])
        ->and(collect($insights['funnel'])->firstWhere('key', 'subscribed')['count'])->toBe(0);
})->with(['incomplete', 'incomplete_expired']);

test('a trial abandoned before its first charge does not count as subscribed, and a later paid subscription does', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $abandoned = adminSignup();
    subscribeAccount($abandoned->account, ['stripe_status' => 'canceled', 'trial_ends_at' => $abandoned->created_at->addDays(7), 'ends_at' => $abandoned->created_at->addDays(7)]);
    $returned = adminSignup();
    subscribeAccount($returned->account, ['stripe_status' => 'canceled', 'created_at' => $returned->created_at->addMinutes(5), 'trial_ends_at' => $returned->created_at->addDays(7), 'ends_at' => $returned->created_at->addDays(7)]);
    subscribeAccount($returned->account, ['created_at' => $returned->created_at->addMinutes(30)]);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals'])->toMatchArray(['signups' => 2, 'subscribed' => 1, 'minutes_to_subscribe' => 30.0]);
});

test('an owner still in a trial counts as trialing, not subscribed, and a converted trial counts from its first charge', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $trialing = adminSignup();
    subscribeAccount($trialing->account, ['stripe_status' => 'trialing', 'created_at' => $trialing->created_at->addMinutes(5), 'trial_ends_at' => $this->now->addDays(5)]);
    $converted = adminSignup();
    subscribeAccount($converted->account, ['created_at' => $converted->created_at->addMinutes(5), 'trial_ends_at' => $converted->created_at->addHours(2)]);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals'])->toMatchArray(['signups' => 2, 'subscribed' => 1, 'trialing' => 1, 'minutes_to_subscribe' => 120.0])
        ->and(collect($insights['funnel'])->firstWhere('key', 'subscribed')['count'])->toBe(1);
});

test('a signup counts as subscribed only when it paid within the conversion window, in this period and the one before', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $this->travelTo($this->now->subDays(40));
    $late = adminSignup();
    $quickBefore = adminSignup();
    $this->travelTo($this->now);
    subscribeAccount($late->account, ['created_at' => $late->created_at->addDays(BuildSignupInsights::CONVERSION_DAYS + 6)]);
    subscribeAccount($quickBefore->account, ['created_at' => $quickBefore->created_at->addDays(3)]);
    $quick = adminSignup();
    subscribeAccount($quick->account, ['created_at' => $quick->created_at->addHour()]);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(29)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals'])->toMatchArray(['signups' => 1, 'subscribed' => 1])
        ->and($insights['previous'])->toMatchArray(['signups' => 3, 'subscribed' => 1])
        ->and($insights['conversion_days'])->toBe(BuildSignupInsights::CONVERSION_DAYS);
});

test('an owner who paid and is trialing again counts once, as subscribed', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $owner = adminSignup();
    subscribeAccount($owner->account, ['stripe_status' => 'canceled', 'created_at' => $owner->created_at->addHour(), 'ends_at' => $owner->created_at->addDays(2)]);
    subscribeAccount($owner->account, ['stripe_status' => 'trialing', 'created_at' => $owner->created_at->addDays(3), 'trial_ends_at' => $this->now->addDays(5)]);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals'])->toMatchArray(['signups' => 1, 'subscribed' => 1, 'trialing' => 0]);
});

test('the funnel loses everyone at a step nobody reached, and has nothing to lose after it', function (): void {
    adminSignup();

    $funnel = collect(BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'))['funnel'])->keyBy('key');

    expect($funnel['persona']['lost'])->toBe(100.0)
        ->and($funnel['goals']['lost'])->toBeNull();
});

test('an owner\'s first subscription decides when they subscribed and what it brings', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month'], 'price_yearly' => [19000, 'year']]);
    $owner = adminSignup();
    $later = subscribeAccount($owner->account, ['stripe_price' => 'price_yearly', 'created_at' => $owner->created_at->addMinutes(90)]);
    $first = subscribeAccount($owner->account, ['stripe_status' => 'canceled', 'ends_at' => $this->now->subHour(), 'created_at' => $owner->created_at->addMinutes(10)]);

    $totals = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'))['totals'];

    expect($totals)->toMatchArray(['subscribed' => 1, 'minutes_to_subscribe' => 10.0, 'new_mrr_cents' => 1900]);
});

test('the period before counts its own signups', function (): void {
    $this->travelTo($this->now->subDays(9));
    adminSignup();
    adminSignup();
    $this->travelTo($this->now);
    adminSignup();

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($insights['totals']['signups'])->toBe(1)
        ->and($insights['previous'])->toMatchArray(['signups' => 2, 'subscribed' => 0, 'subscribed_rate' => 0.0])
        ->and($insights['changes'])->toBe(['signups' => -50.0, 'subscribed_rate' => null, 'new_mrr_cents' => null, 'minutes_to_subscribe' => null]);
});

test('the funnel counts neither an imported nor a failed post as sent', function (): void {
    $owner = adminSignup();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::X]);
    Post::factory()->forAccount($channel)->imported()->create();
    Post::factory()->forAccount($channel)->failed()->create(['user_id' => $owner->id]);

    $funnel = collect(BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'))['funnel'])->pluck('count', 'key');

    expect($funnel['connected'])->toBe(1)
        ->and($funnel['published'])->toBe(0);
});

test('an owner with a channel in two workspaces counts once as connected', function (): void {
    $owner = adminSignup();
    Workspace::factory()->count(2)->create(['user_id' => $owner->id, 'account_id' => $owner->account_id])
        ->each(fn (Workspace $workspace) => SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::X]));

    $funnel = collect(BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'))['funnel'])->pluck('count', 'key');

    expect($funnel['connected'])->toBe(1);
});

test('the goals drop an answer that is no longer a goal, and the sources count each owner\'s with its label', function (): void {
    adminSignup(['goals' => ['save_time', 'retired_goal'], 'referral_source' => 'reddit']);
    adminSignup(['referral_source' => 'reddit']);

    $insights = BuildSignupInsights::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'));

    expect(collect($insights['goals'])->pluck('value')->all())->toBe(['save_time'])
        ->and($insights['referral_sources'])->toHaveCount(1)
        ->and($insights['referral_sources'][0])->toMatchArray(['value' => 'reddit', 'label' => 'Reddit', 'count' => 2]);
});

test('a user who is not an admin cannot see the signup insights', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.billing.insights.index'))
        ->assertForbidden();
});
