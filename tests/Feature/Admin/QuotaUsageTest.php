<?php

declare(strict_types=1);

use App\Actions\Admin\Quota\BuildQuotaUsage;
use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\WalletOperation;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Admin\Quota\YouTubeQuota;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config()->set('admin.quotas.youtube', [
        'enabled' => true,
        'project_id' => 'trypost-test',
        'credentials' => 'secret',
        'timezone' => 'America/Los_Angeles',
    ]);
    config()->set('admin.quotas.x', ['enabled' => true, 'bearer_token' => 'x-bearer']);
});

test('the cards show the latest readings, each YouTube quota with its daily limit and label', function () {
    $youtube = ['quotas' => [['metric' => 'youtube.googleapis.com/video_insert', 'usage' => 25, 'limits' => [['name' => 'defaultVideoInsertPerDayPerProject', 'value' => 100]]]], 'since' => now('America/Los_Angeles')->startOfDay()->utc()->toIso8601String()];
    $x = ['credits' => ['total_balance' => 54.2], 'usage' => ['project_usage' => 12254]];
    QuotaSnapshot::put(QuotaSource::YouTube, $youtube);
    QuotaSnapshot::put(QuotaSource::X, $x);

    $cards = BuildQuotaUsage::execute(new DateRange(CarbonImmutable::parse(now('UTC')->subDays(29)->toDateString(), 'UTC'), CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($cards['youtube'])->toMatchArray(['configured' => true, 'since' => $youtube['since']])
        ->and($cards['youtube']['quotas'])->toBe([['key' => 'video_insert', 'label' => 'Video uploads', 'usage' => 25, 'daily_limit' => 100]])
        ->and($cards['x'])->toMatchArray(['configured' => true, 'credits' => $x['credits']])
        ->and($cards['x']['usage']['project_usage'])->toBe(12254)
        ->and($cards['x'])->not->toHaveKeys(['spend_today', 'posts_today'])
        ->and($cards['youtube'])->not->toHaveKey('uploads_today');
});

test('the x card estimates the cost of every day of the range', function () {
    $today = now('UTC')->toDateString();
    $yesterday = now('UTC')->subDay()->toDateString();
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => [
        ['date' => $yesterday, 'usage' => 200],
        ['date' => $today, 'usage' => 100],
    ]]]);

    $x = BuildQuotaUsage::execute(new DateRange(CarbonImmutable::parse(now('UTC')->subDays(29)->toDateString(), 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'))['x'];

    expect($x['estimate'])->toHaveCount(30)
        ->and(collect($x['estimate'])->last()['date'])->toBe($today)
        ->and(collect($x['estimate'])->firstWhere('date', $yesterday)['reads'])->toBe(200)
        ->and($x['prices'])->toBe([
            'read' => WalletOperation::XPostRead->priceMicros() / Micros::PER_DOLLAR,
            'plain' => WalletOperation::XPostCreate->priceMicros() / Micros::PER_DOLLAR,
            'with_link' => WalletOperation::XPostCreateWithUrl->priceMicros() / Micros::PER_DOLLAR,
        ]);
});

test('the x daily usage is cut to the chosen range', function () {
    $today = now('UTC')->toDateString();
    $old = now('UTC')->subDays(40)->toDateString();
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['project_usage' => 1, 'daily_project_usage' => [
        ['date' => $old, 'usage' => 999],
        ['date' => $today, 'usage' => 100],
    ], 'daily_client_app_usage' => [
        ['client_app_id' => 'app-1', 'usage' => [['date' => $old, 'usage' => 999], ['date' => $today, 'usage' => 60]]],
    ]]]);

    $cards = BuildQuotaUsage::execute(new DateRange(CarbonImmutable::parse(now('UTC')->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($today, 'UTC'), timezone: 'UTC'));

    expect($cards['x']['usage']['daily_project_usage'])->toBe([['date' => $today, 'usage' => 100]])
        ->and($cards['x']['usage']['daily_client_app_usage'])->toBe([['client_app_id' => 'app-1', 'usage' => [['date' => $today, 'usage' => 60]]]])
        ->and($cards['x']['estimate'])->toHaveCount(7);
});

test('the quotas page shows 7, 30, 60 or 90 days of X, 30 by default', function () {
    $this->actingAs(admin());

    $this->get(route('admin.quotas.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.range', '30d')
            ->where('ranges', ['7d', '30d', '60d', '90d']));

    $this->get(route('admin.quotas.index', ['range' => '90d']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.range', '90d')->has('quotas.x.estimate', 90));

    $this->get(route('admin.quotas.index', ['range' => 'custom']))
        ->assertSessionHasErrors('range');
});

test('a source that is off reads as not configured', function () {
    config()->set('admin.quotas.youtube.enabled', false);
    config()->set('admin.quotas.x.bearer_token', null);

    $cards = BuildQuotaUsage::execute(new DateRange(CarbonImmutable::parse(now('UTC')->subDays(29)->toDateString(), 'UTC'), CarbonImmutable::parse(now('UTC')->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($cards['youtube']['configured'])->toBeFalse()
        ->and($cards['x']['configured'])->toBeFalse();
});

test('the admin quotas page renders both cards', function () {
    $this->actingAs(admin())
        ->get(route('admin.quotas.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/quotas/Index')
            ->has('quotas.youtube')
            ->has('quotas.x'),
        );
});

test('a youtube quota without a limit named per day takes its highest limit, and an unknown quota is named from its metric', function () {
    expect(YouTubeQuota::present(['metric' => 'youtube.googleapis.com/channels_list', 'usage' => 3, 'limits' => [['name' => 'perMinute', 'value' => 10], ['name' => 'perHour', 'value' => 60]]]))
        ->toBe(['key' => 'channels_list', 'label' => 'Channels List', 'usage' => 3, 'daily_limit' => 60])
        ->and(YouTubeQuota::present(['metric' => 'youtube.googleapis.com/default', 'usage' => 0, 'limits' => []]))
        ->toBe(['key' => 'default', 'label' => 'API units', 'usage' => 0, 'daily_limit' => null]);
});
