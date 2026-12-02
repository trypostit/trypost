<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->admin = admin(['name' => 'Admin']);
});

test('lists users newest first', function () {
    $this->travel(-2)->days();
    $older = User::factory()->create(['name' => 'Older']);
    $this->travelBack();
    $newer = User::factory()->create(['name' => 'Newer']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/users/Index')
            ->where('users.data.0.id', $newer->id)
            ->where('users.data.1.id', $this->admin->id)
            ->where('users.data.2.id', $older->id)
            ->has('users.meta')
            ->where('filters', ['status' => 'all', 'search' => '']),
        );
});

test('the search matches a user by name or email, ignoring case', function (string $search, array $names) {
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@navy.test']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@math.test']);
    User::factory()->create(['name' => 'Agent 007', 'email' => 'bond@mi6.test']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['search' => $search]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users.data', fn ($users) => collect($users)->pluck('name')->sort()->values()->all() === $names)
            ->where('filters.search', $search),
        );
})->with([
    'name, any case' => ['HoPPer', ['Grace Hopper']],
    'email' => ['navy.test', ['Grace Hopper']],
    'a lone zero' => ['0', ['Agent 007']],
    'nobody' => ['turing', []],
]);

test('the search narrows the blocked tab too', function () {
    User::factory()->blocked()->create(['name' => 'Grace Hopper']);
    User::factory()->create(['name' => 'Hopper Active']);
    User::factory()->blocked()->create(['name' => 'Ada Lovelace']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['status' => 'blocked', 'search' => 'hopper']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Grace Hopper')
            ->where('filters', ['status' => 'blocked', 'search' => 'hopper']),
        );
});

test('the status filter shows everyone, those with or without a plan, or only blocked users', function (string $status, array $names) {
    $plan = Plan::where('slug', Slug::Socials)->firstOrFail();
    User::factory()->blocked()->create(['name' => 'Grace Hopper'])->account->update(['plan_id' => $plan->id]);
    User::factory()->create(['name' => 'Hopper Active'])->account->update(['plan_id' => $plan->id]);
    User::factory()->blocked()->create(['name' => 'Ada Lovelace']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['status' => $status]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users.data', fn ($users) => collect($users)->pluck('name')->sort()->values()->all() === $names)
            ->where('filters.status', $status),
        );
})->with([
    'everyone' => ['all', ['Ada Lovelace', 'Admin', 'Grace Hopper', 'Hopper Active']],
    'with a plan' => ['with_plan', ['Grace Hopper', 'Hopper Active']],
    'without a plan' => ['no_plan', ['Ada Lovelace', 'Admin']],
    'only the blocked' => ['blocked', ['Ada Lovelace', 'Grace Hopper']],
]);

test('a user who is not an admin cannot list or open users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.users.show', $user))->assertForbidden();
});

test('lists and opens users, where app access reads the subscriptions', function () {
    $this->travel(-1)->days();
    $subscribed = User::factory()->create();
    subscribeAccount($subscribed->account);
    $this->travelBack();
    $unsubscribed = User::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users.data.0.id', $unsubscribed->id)
            ->where('users.data.0.has_app_access', false)
            ->where('users.data.2.id', $subscribed->id)
            ->where('users.data.2.has_app_access', true),
        );

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $unsubscribed))
        ->assertOk();
});

test('lists users without a query per avatar', function () {
    $avatarQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();

        return collect(DB::getQueryLog())->filter(fn (array $query): bool => Str::contains(data_get($query, 'query'), 'medias'))->count();
    };

    $withOneUser = $avatarQueries();
    User::factory()->count(3)->create();

    expect($avatarQueries())->toBe($withOneUser);
});

test('an unknown status filter is refused', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['status' => 'deleted']))
        ->assertSessionHasErrors('status');
});
