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

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::now('UTC')->startOfDay()->addHours(12));
});

test('counts published and failed posts per day and network', function (): void {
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

test('ignores posts outside the range, imported posts and posts that did not finish', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, CarbonImmutable::now('UTC')->subDays(8));
    $imported = Post::factory()->forAccount($x)->imported()->create();
    $publishing = Post::factory()->forAccount($x)->publishing()->create();
    Post::factory()->forAccount($x)->scheduled()->create();
    Post::query()->whereKey([$imported->id, $publishing->id])->toBase()->update(['publication_updated_at' => now()]);

    $today = CarbonImmutable::now('UTC');

    expect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'))['totals'])->toMatchArray(['published' => 0, 'failed' => 0]);
});

test('filters by one or more platforms', function (): void {
    $today = CarbonImmutable::now('UTC')->toDateString();
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::X]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedIn]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedInPage]), CarbonImmutable::now('UTC'));
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::Threads]), CarbonImmutable::now('UTC'));

    expect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today, 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'), [Platform::X])['totals'])->toMatchArray(['published' => 1])
        ->and(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today, 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'), [Platform::X, Platform::LinkedIn, Platform::LinkedInPage])['totals'])->toMatchArray(['published' => 3]);
});

test('groups the most frequent errors per network', function (): void {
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

test('the admin posts page reads the range and networks like Insights', function (): void {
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

test('the by-network table puts every way of connecting a network together', function (): void {
    $now = CarbonImmutable::now('UTC');
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::Instagram]), $now);
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::InstagramFacebook]), $now);

    $networks = collect(BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($now->toDateString(), 'UTC'), CarbonImmutable::parse($now->toDateString(), 'UTC'), timezone: 'UTC'))['networks']);

    expect($networks)->toHaveCount(1)
        ->and($networks->sole())->toMatchArray(['network' => 'instagram', 'published' => 2]);
});

test('breaks failures down by cause, posts by origin and by post type', function (): void {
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

test('counts each post on the day it went out in the viewer\'s zone', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $today = CarbonImmutable::now('UTC')->startOfDay();
    channelPostAt($x, $today->addHour());

    $saoPaulo = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'));
    $utc = BuildPublishingStats::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect(collect($saoPaulo['chart']['periods'])->pluck('published')->all())->toBe([1, 0])
        ->and(collect($utc['chart']['periods'])->pluck('published')->all())->toBe([0, 1]);
});

test('a post counts as sent when it was published, never when a later write moved its publication; a failure by when it failed', function (): void {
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

test('picks the grouping by the length of the range and covers every day once', function (int $days, string $resolution): void {
    $today = CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC');

    $chart = BuildPublishingStats::execute(new DateRange($today->subDays($days - 1), $today, timezone: 'UTC'))['chart'];

    expect($chart['resolution'])->toBe($resolution)
        ->and(collect($chart['periods'])->sum(fn (array $period): int => (int) CarbonImmutable::parse($period['start'])->diffInDays(CarbonImmutable::parse($period['end'])) + 1))->toBe($days);
})->with([
    '90 days' => [90, 'daily'],
    '92 days' => [92, 'daily'],
    '93 days' => [93, 'weekly'],
    '184 days' => [184, 'weekly'],
    '185 days' => [185, 'monthly'],
]);

test('counts each post in the month it went out, the first month starting with the range', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $thisMonth = CarbonImmutable::now('UTC')->startOfMonth();
    $start = $thisMonth->subMonths(10)->addDays(14);
    $lastMonth = $thisMonth->subMonthNoOverflow();
    channelPostAt($x, $start->subDay()->addHours(12));
    channelPostAt($x, $start->addHours(12));
    channelPostAt($x, $lastMonth->addHours(2));
    channelPostAt($x, $lastMonth->addDays(10), 'failed');
    channelPostAt($x, $thisMonth->addHours(2));
    $range = new DateRange($start, CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC'), timezone: 'UTC');

    $stats = BuildPublishingStats::execute($range);
    $months = collect($stats['chart']['periods'])->keyBy('start');

    expect($stats['chart']['resolution'])->toBe('monthly')
        ->and($stats['chart']['periods'])->toHaveCount(11)
        ->and($stats['chart']['periods'][0])->toBe(['start' => $start->toDateString(), 'end' => $start->endOfMonth()->toDateString(), 'published' => 1, 'failed' => 0])
        ->and($months[$lastMonth->toDateString()])->toMatchArray(['end' => $lastMonth->endOfMonth()->toDateString(), 'published' => 1, 'failed' => 1])
        ->and($months[$thisMonth->toDateString()])->toMatchArray(['published' => 1, 'failed' => 0])
        ->and(collect($stats['chart']['periods'])->sum('published'))->toBe($stats['totals']['published'])
        ->and(collect($stats['chart']['periods'])->sum('failed'))->toBe($stats['totals']['failed']);
});

test('counts each post in the week it went out, on the weeks of the start of week given', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $saturday = CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC')->previous(CarbonImmutable::SATURDAY);
    channelPostAt($x, $saturday->subWeek()->addHours(12));
    channelPostAt($x, $saturday->subDays(6)->addHours(12));
    channelPostAt($x, $saturday->subDays(5)->addHours(12), 'failed');
    $range = new DateRange($saturday->subWeeks(15)->addDay(), $saturday, timezone: 'UTC');

    $stats = BuildPublishingStats::execute($range, [], WeekStart::Sunday);
    $weeks = collect($stats['chart']['periods'])->keyBy('start');

    expect($stats['chart']['resolution'])->toBe('weekly')
        ->and($stats['chart']['periods'])->toHaveCount(15)
        ->and($weeks[$saturday->subWeeks(2)->addDay()->toDateString()])->toBe(['start' => $saturday->subWeeks(2)->addDay()->toDateString(), 'end' => $saturday->subWeek()->toDateString(), 'published' => 1, 'failed' => 0])
        ->and($weeks[$saturday->subDays(6)->toDateString()])->toBe(['start' => $saturday->subDays(6)->toDateString(), 'end' => $saturday->toDateString(), 'published' => 1, 'failed' => 1])
        ->and(collect($stats['chart']['periods'])->sum('published'))->toBe(2);
});

test('cuts the first and last weeks at the range and still counts their posts', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $saturday = CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC')->previous(CarbonImmutable::SATURDAY);
    $sunday = $saturday->subWeeks(15)->addDay();
    channelPostAt($x, $sunday->addHours(12));
    channelPostAt($x, $saturday->addHours(12), 'failed');

    $stats = BuildPublishingStats::execute(new DateRange($sunday, $saturday, timezone: 'UTC'), [], WeekStart::Monday);
    $periods = $stats['chart']['periods'];

    expect($periods)->toHaveCount(16)
        ->and($periods[0])->toBe(['start' => $sunday->toDateString(), 'end' => $sunday->toDateString(), 'published' => 1, 'failed' => 0])
        ->and(collect($periods)->last())->toBe(['start' => $saturday->subDays(5)->toDateString(), 'end' => $saturday->toDateString(), 'published' => 0, 'failed' => 1])
        ->and(collect($periods)->sum('published'))->toBe($stats['totals']['published'])
        ->and(collect($periods)->sum('failed'))->toBe($stats['totals']['failed']);
});

test('the chart counts only the networks filtered', function (): void {
    $today = CarbonImmutable::now('UTC');
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::X]), $today);
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedIn]), $today);
    $range = new DateRange(CarbonImmutable::parse($today->subDays(200)->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC');

    expect(collect(BuildPublishingStats::execute($range, [Platform::X])['chart']['periods'])->sum('published'))->toBe(1)
        ->and(collect(BuildPublishingStats::execute($range)['chart']['periods'])->sum('published'))->toBe(2);
});

test('counts a post in the month of the viewer\'s zone', function (): void {
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    $thisMonth = CarbonImmutable::now('UTC')->startOfMonth();
    channelPostAt($x, $thisMonth->addHour());
    $year = fn (string $timezone): DateRange => new DateRange($thisMonth->subMonths(11), CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC'), timezone: $timezone);

    $saoPaulo = collect(BuildPublishingStats::execute($year('America/Sao_Paulo'))['chart']['periods'])->keyBy('start');
    $utc = collect(BuildPublishingStats::execute($year('UTC'))['chart']['periods'])->keyBy('start');

    expect($saoPaulo[$thisMonth->subMonthNoOverflow()->toDateString()]['published'])->toBe(1)
        ->and($saoPaulo[$thisMonth->toDateString()]['published'])->toBe(0)
        ->and($utc[$thisMonth->toDateString()]['published'])->toBe(1);
});

test('the admin posts page groups weeks by the admin\'s start of week', function (WeekStart $weekStart): void {
    $today = CarbonImmutable::now('UTC');

    $this->actingAs(admin(['week_starts_on' => $weekStart, 'timezone' => 'UTC']))
        ->get(route('admin.posts.index', ['range' => 'custom', 'start' => $today->subDays(119)->toDateString(), 'end' => $today->toDateString()]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('insights.chart.resolution', 'weekly')
            ->where('insights.chart.periods.1.start', fn (string $start): bool => CarbonImmutable::parse($start)->dayOfWeek === $weekStart->firstDay())
            ->where('insights.chart.periods.0.end', fn (string $end): bool => CarbonImmutable::parse($end)->dayOfWeek === $weekStart->lastDay()),
        );
})->with([WeekStart::Monday, WeekStart::Sunday]);
