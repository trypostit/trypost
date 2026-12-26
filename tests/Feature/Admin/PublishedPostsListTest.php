<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;

test('the published tab lists what TryPost published, the latest first, never failed, unfinished or imported posts', function (): void {
    $owner = workspaceOwner(['name' => 'Owner'], ['name' => 'Acme']);
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);
    $older = channelPostAt($channel, now()->subHours(2), 'published', ['user_id' => $owner->id, 'content' => '<p>Launch day</p>']);
    $newer = channelPostAt($channel, now()->subHour(), 'published', ['user_id' => $owner->id]);
    channelPostAt($channel, now()->subMinutes(10), 'failed', ['user_id' => $owner->id]);
    Post::factory()->forAccount($channel)->scheduled()->create(['user_id' => $owner->id]);
    Post::factory()->forAccount($channel)->imported()->create();

    $this->actingAs(admin())
        ->get(route('admin.posts.index', ['tab' => 'published']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/posts/Index')
            ->has('published.data', 2)
            ->where('published.data.0.id', $newer->id)
            ->where('published.data.1.id', $older->id)
            ->where('published.data.1.content', 'Launch day')
            ->where('published.data.1.workspace_name', 'Acme')
            ->where('published.data.1.owner_name', 'Owner')
            ->where('published.data.1.platform_url', $older->platform_url)
            ->missing('failed'),
        );
});

test('the published tab filters by network and drops the link of a post the network deleted', function (): void {
    $owner = workspaceOwner();
    $x = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::LinkedInPage]);
    channelPostAt($x, now()->subHour(), 'published', ['user_id' => $owner->id]);
    $deleted = channelPostAt($linkedin, now()->subHour(), 'deletedOnNetwork', ['user_id' => $owner->id]);

    $this->actingAs(admin())
        ->get(route('admin.posts.index', ['tab' => 'published', 'networks' => ['linkedin']]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('published.data', 1)
            ->where('published.data.0.id', $deleted->id)
            ->where('published.data.0.deleted_on_network', true)
            ->where('published.data.0.platform_url', null),
        );
});

test('the post lists are sent only with their own tab, and the insights only without one', function (): void {
    $admin = admin();

    $this->actingAs($admin)
        ->get(route('admin.posts.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('insights.totals')
            ->missing('published')
            ->missing('failed'),
        );

    $this->actingAs($admin)
        ->get(route('admin.posts.index', ['tab' => 'failed']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('failed.data')
            ->missing('insights')
            ->missing('published'),
        );
});

test('posts published at the same moment keep one order, the latest created first', function (): void {
    $owner = workspaceOwner();
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);
    $at = now()->subHour()->startOfSecond();
    $ids = collect(range(1, 3))
        ->map(fn (): string => channelPostAt($channel, $at, 'published', ['user_id' => $owner->id])->id)
        ->sortDesc()
        ->values()
        ->all();

    $this->actingAs(admin())
        ->get(route('admin.posts.index', ['tab' => 'published']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('published.data', fn (Collection $rows): bool => $rows->pluck('id')->all() === $ids),
        );
});

test('a user who is not an admin cannot see the published posts', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.posts.index', ['tab' => 'published']))
        ->assertForbidden();
});
