<?php

declare(strict_types=1);

use App\Enums\PostHog\WelcomeEvent;
use App\Enums\User\ReferralSource;
use App\Jobs\PostHog\SendEvent;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->user = User::factory()->create(['referral_source' => null, 'created_at' => now()->subDays(2)]);
    $workspace = Workspace::factory()->create([
        'account_id' => $this->user->account_id,
        'user_id' => $this->user->id,
    ]);
    $workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($this->user->account);
});

test('a user inside the app who has not answered is asked where they found us', function (): void {
    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where(
            'referralSources',
            array_map(fn (ReferralSource $source): string => $source->value, ReferralSource::cases()),
        ));
});

test('the question is not shared once answered, on self-hosted, before app access or in the first hour', function (Closure $setup): void {
    $setup($this->user);

    $this->actingAs($this->user->fresh())
        ->followingRedirects()
        ->get(route('app.calendar'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('referralSources', null));
})->with([
    'answered' => [fn (User $user) => $user->update(['referral_source' => ReferralSource::Google->value])],
    'self-hosted' => [fn () => config(['trypost.self_hosted' => true])],
    'no app access' => [fn (User $user) => $user->account->subscriptions()->delete()],
    'signed up less than an hour ago' => [fn (User $user) => $user->forceFill(['created_at' => now()->subMinutes(59)])->save()],
]);

test('the question shows on the first page after subscribing, though Welcome was seen without app access', function (Closure $access): void {
    $this->user->account->subscriptions()->delete();

    $this->actingAs($this->user->fresh())
        ->followingRedirects()
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->where('referralSources', null));

    $access($this->user->account->fresh());

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->where(
            'referralSources',
            array_map(fn (ReferralSource $source): string => $source->value, ReferralSource::cases()),
        ));
})->with([
    'trial without a card' => [fn (Account $account) => $account->forceFill(['trial_ends_at' => now()->addDays(7)])->save()],
    'subscription' => [fn (Account $account) => subscribeAccount($account)],
]);

test('whether to ask is cached for five minutes', function (): void {
    $this->user->forceFill(['created_at' => now()->subMinutes(58)])->save();

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->where('referralSources', null));

    $this->travel(4)->minutes();

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->where('referralSources', null));

    $this->travel(2)->minutes();

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->whereNotNull('referralSources'));
});

test('answering stores the source, mirrors it to PostHog and goes back', function (): void {
    config(['services.posthog.enabled' => true, 'services.posthog.api_key' => 'phc_test']);
    Bus::fake();

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->whereNotNull('referralSources'));

    $this->actingAs($this->user->fresh())
        ->from(route('app.calendar'))
        ->post(route('app.referral-source.store'), ['referral_source' => ReferralSource::ProductHunt->value])
        ->assertRedirect(route('app.calendar'));

    expect($this->user->fresh()->referral_source)->toBe(ReferralSource::ProductHunt);
    Bus::assertDispatched(SendEvent::class, fn (SendEvent $event): bool => $event->method === 'capture'
        && data_get($event->payload, 'event') === WelcomeEvent::Referral->value
        && data_get($event->payload, 'properties.referral_source') === ReferralSource::ProductHunt->value);

    $this->actingAs($this->user->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn ($page) => $page->where('referralSources', null));
});

test('answering requires a valid source', function (array $payload): void {
    $this->actingAs($this->user->fresh())
        ->post(route('app.referral-source.store'), $payload)
        ->assertSessionHasErrors('referral_source');

    expect($this->user->fresh()->referral_source)->toBeNull();
})->with([
    'missing' => [[]],
    'invalid' => [['referral_source' => 'not-a-source']],
]);
