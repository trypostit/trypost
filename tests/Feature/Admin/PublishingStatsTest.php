<?php

declare(strict_types=1);

use App\Actions\Admin\BuildDashboard;
use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Dto\Analytics\DateRange;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\WeekStart;
use App\Models\Post;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::now('UTC')->startOfDay()->addHours(12));
});

test('counts published and failed posts per day and network', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $linkedin = SocialAccount::factory()->create(['platform' => Platform::LinkedIn]);
    $today = CarbonImmutable::now('UTC');
    $yesterday = $today->subDay();

    channelPostAt($x, $today);
    channelPostAt($x, $today, 'failed', ['error_message' => 'Rate limit']);
    channelPostAt($linkedin, $yesterday);
    channelPostAt($linkedin, $yesterday, 'deletedOnNetwork');

    $stats = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    $days = collect($stats['chart']['periods'])->keyBy('start');

    expect($stats['chart']['resolution'])->toBe('daily')
        ->and($stats['chart']['periods'])->toHaveCount(7)
        ->and($days[$today->toDateString()])->toMatchArray(['published' => 1, 'failed' => 1])
        ->and($days[$yesterday->toDateString()])->toMatchArray(['published' => 2, 'failed' => 0])
        ->and($stats['totals'])->toMatchArray(['published' => 3, 'failed' => 1])
        ->and(collect($stats['networks'])->firstWhere('network', 'x'))->toMatchArray(['published' => 1, 'failed' => 1, 'failure_rate' => 50.0])
        ->and(collect($stats['networks'])->firstWhere('network', 'linkedin'))->toMatchArray(['published' => 2, 'failed' => 0]);
});

test('ignores posts outside the range, imported posts and posts that did not finish', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, CarbonImmutable::now('UTC')->subDays(8));
    $imported = Post::factory()->forAccount($x)->imported()->create();
    $publishing = Post::factory()->forAccount($x)->publishing()->create();
    Post::factory()->forAccount($x)->scheduled()->create();
    Post::query()->whereKey([$imported->id, $publishing->id])->toBase()->update(['publication_updated_at' => now()]);

    $today = CarbonImmutable::now('UTC');

    expect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'))['totals'])->toMatchArray(['published' => 0, 'failed' => 0]);
});

test('filters by one or more platforms', function () {
    $today = CarbonImmutable::now('UTC')->toDateString();
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::X]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedIn]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedInPage]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::Threads]), CarbonImmutable::now('UTC'));

    expect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today, 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'), [Platform::X])['totals'])->toMatchArray(['published' => 1])
        ->and(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today, 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'), [Platform::X, Platform::LinkedIn, Platform::LinkedInPage])['totals'])->toMatchArray(['published' => 3]);
});

test('groups the most frequent errors per network', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $now = CarbonImmutable::now('UTC');

    channelPostAt($x, $now, 'failed', ['error_message' => 'Rate limit']);
    channelPostAt($x, $now, 'failed', ['error_message' => 'Rate limit']);
    channelPostAt($x, $now, 'failed', ['error_message' => 'Token expired']);

    expect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($now->toDateString(), 'UTC'), CarbonImmutable::parse($now->toDateString(), 'UTC'), timezone: 'UTC'))['top_errors'])->toBe([
        ['platform' => 'x', 'network' => 'x', 'category' => 'unknown', 'message' => 'Rate limit', 'count' => 2],
        ['platform' => 'x', 'network' => 'x', 'category' => 'unknown', 'message' => 'Token expired', 'count' => 1],
    ]);
});

test('the admin posts page reads the range and networks like Insights', function () {
    $admin = admin();
    $today = CarbonImmutable::now('UTC');
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedInPage]), $today);
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::X]), $today);

    $this->actingAs($admin)
        ->get(route('admin.posts.index', ['range' => '7d', 'networks' => ['linkedin']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/posts/Index')
            ->has('insights.chart.periods', 7)
            ->where('insights.totals.published', 1)
            ->where('filters.range', '7d')
            ->where('filters.networks', ['linkedin'])
            ->where('range.end', $today->toDateString()),
        );

    $this->actingAs($admin)
        ->get(route('admin.posts.index', ['range' => 'custom', 'start' => $today->subDays(2)->toDateString(), 'end' => $today->toDateString()]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('insights.chart.periods', 3));

    $this->actingAs($admin)
        ->get(route('admin.posts.index', ['range' => 'custom']))
        ->assertSessionHasErrors(['start', 'end']);

    $this->actingAs($admin)
        ->get(route('admin.posts.index', ['networks' => ['myspace']]))
        ->assertSessionHasErrors('networks.0');
});

test('the by-network table puts every way of connecting a network together', function () {
    $now = CarbonImmutable::now('UTC');
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::Instagram]), $now);
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::InstagramFacebook]), $now);

    $networks = collect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($now->toDateString(), 'UTC'), CarbonImmutable::parse($now->toDateString(), 'UTC'), timezone: 'UTC'))['networks']);

    expect($networks)->toHaveCount(1)
        ->and($networks->sole())->toMatchArray(['network' => 'instagram', 'published' => 2]);
});

test('breaks failures down by cause, posts by origin and by post type', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $today = CarbonImmutable::now('UTC');

    $rateLimited = channelPostAt($x, $today, 'failed', ['error_message' => 'Too many']);
    Post::query()->whereKey($rateLimited->id)->toBase()->update(['error_context' => json_encode(['category' => 'rate_limit']), 'created_via' => 'api']);
    channelPostAt($x, $today, 'failed', ['error_message' => 'Odd']);
    $viaMcp = channelPostAt($x, $today);
    Post::query()->whereKey($viaMcp->id)->toBase()->update(['created_via' => 'mcp']);

    $stats = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect(collect($stats['categories'])->pluck('count', 'category')->all())->toEqual(['rate_limit' => 1, 'unknown' => 1])
        ->and(collect($stats['created_via'])->pluck('published', 'created_via')->all())->toEqual(['api' => 0, 'mcp' => 1, 'web' => 0])
        ->and(collect($stats['top_errors'])->firstWhere('message', 'Too many'))->toMatchArray(['category' => 'rate_limit', 'network' => 'x'])
        ->and($stats['content_types'][0])->toMatchArray(['platform' => 'x', 'platform_label' => 'X', 'published' => 1, 'failed' => 2]);
});

test('counts each post on the day it went out in the viewer\'s zone', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $today = CarbonImmutable::now('UTC')->startOfDay();
    channelPostAt($x, $today->addHour());

    $saoPaulo = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'));
    $utc = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect(collect($saoPaulo['chart']['periods'])->pluck('published')->all())->toBe([1, 0])
        ->and(collect($utc['chart']['periods'])->pluck('published')->all())->toBe([0, 1]);
});

test('a post counts as sent when it was published, never when a later write moved its publication; a failure by when it failed', function () {
    $owner = workspaceOwner();
    $x = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);
    $now = CarbonImmutable::now('UTC');
    $old = channelPostAt($x, $now->subDays(60), 'deletedOnNetwork');
    Post::query()->whereKey($old->id)->toBase()->update(['publication_updated_at' => $now->subHour()]);
    $failure = Post::factory()->forAccount($x)->failed()->create();
    Post::query()->whereKey($failure->id)->toBase()->update(['publication_updated_at' => $now->subHour(), 'published_at' => null]);
    $week = new DateRange(CarbonImmutable::parse($now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($now->toDateString(), 'UTC'), timezone: 'UTC');

    $stats = BuildPublishingStats::execute($week);

    expect($stats['totals'])->toMatchArray(['published' => 0, 'failed' => 1])
        ->and(collect($stats['chart']['periods'])->firstWhere('start', $now->toDateString()))->toBe(['start' => $now->toDateString(), 'end' => $now->toDateString(), 'published' => 0, 'failed' => 1])
        ->and(collect(BuildNetworkHealth::execute())->firstWhere('platform', 'x')['last_24h'])->toMatchArray(['published' => 0, 'failed' => 1])
        ->and(BuildDashboard::execute('UTC')['last_24h'])->toMatchArray(['published' => 0, 'failed' => 1]);
});

test('groups a long range by month and a mid-length one by the admin\'s weeks', function () {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $thisMonth = CarbonImmutable::now('UTC')->startOfMonth();
    $lastMonth = $thisMonth->subMonthNoOverflow();
    channelPostAt($x, $thisMonth->addHours(2));
    channelPostAt($x, $lastMonth->addHours(2));
    channelPostAt($x, $lastMonth->addDays(10), 'failed');
    $year = new DateRange(CarbonImmutable::parse($thisMonth->subMonths(11)->toDateString(), 'UTC'), CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC'), timezone: 'UTC');

    $chart = BuildPublishingStats::execute($year)['chart'];
    $months = collect($chart['periods'])->keyBy('start');

    expect($chart['resolution'])->toBe('monthly')
        ->and($chart['periods'])->toHaveCount(12)
        ->and($months[$thisMonth->toDateString()])->toMatchArray(['published' => 1, 'failed' => 0])
        ->and($months[$lastMonth->toDateString()])->toMatchArray(['end' => $lastMonth->endOfMonth()->toDateString(), 'published' => 1, 'failed' => 1]);

    $sunday = CarbonImmutable::parse('last sunday', 'UTC');
    $halfYear = new DateRange($sunday->subWeeks(20)->addDay(), $sunday, timezone: 'UTC');
    $weeks = BuildPublishingStats::execute($halfYear, [], WeekStart::Sunday)['chart'];

    expect($weeks['resolution'])->toBe('weekly')
        ->and(collect($weeks['periods'])->last())->toMatchArray(['start' => $sunday->toDateString(), 'end' => $sunday->toDateString()]);
});
