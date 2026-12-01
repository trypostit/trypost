<?php

declare(strict_types=1);

use App\Actions\Admin\BuildDashboard;
use App\Enums\Admin\QuotaSource;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Admin\PublishOutcomes;
use App\Support\Admin\Quota\QuotaSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

test('sums up the last 24 hours of publishing', function () {
    $now = CarbonImmutable::now('UTC');

    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);

    foreach (['published', 'published', 'failed'] as $state) {
        channelPostAt($channel, $now->subHour(), $state);
    }

    $dashboard = BuildDashboard::execute('UTC');

    expect($dashboard)->not->toHaveKeys(['users', 'accounts'])
        ->and($dashboard['last_24h'])->toMatchArray(['published' => 2, 'failed' => 1])
        ->and($dashboard['publishing_days'])->toHaveCount(14);
});

test('flags a network failing often, posts stuck publishing and quotas running out', function () {
    $now = CarbonImmutable::now('UTC');
    $failing = SocialAccount::factory()->create(['platform' => Platform::LinkedInPage]);
    $noisy = SocialAccount::factory()->create(['platform' => Platform::GoogleBusiness]);

    foreach (['failed', 'failed', 'failed', 'published'] as $state) {
        channelPostAt($failing, $now->subHour(), $state);
    }

    foreach (['failed', 'published'] as $state) {
        channelPostAt($noisy, $now->subHour(), $state);
    }

    $stuck = Post::factory()->forAccount($failing)->create();
    Post::query()->whereKey($stuck->id)->toBase()->update(['publish_status' => PublishStatus::Publishing, 'publication_updated_at' => $now->subHour()]);
    $fresh = Post::factory()->forAccount($failing)->create();
    Post::query()->whereKey($fresh->id)->toBase()->update(['publish_status' => PublishStatus::Publishing, 'publication_updated_at' => $now->subMinutes(5)]);

    QuotaSnapshot::put(QuotaSource::YouTube, ['quotas' => [['metric' => 'youtube.googleapis.com/default', 'usage' => 9000, 'limits' => [['name' => 'defaultPerDayPerProject', 'value' => 10000]]]]]);
    QuotaSnapshot::put(QuotaSource::X, ['credits' => ['total_balance' => 4.5]]);

    $attention = BuildDashboard::execute('UTC')['attention'];

    expect(collect($attention['networks'])->pluck('platform')->all())->toBe(['linkedin-page'])
        ->and($attention['networks'][0]['network'])->toBe('linkedin')
        ->and($attention['stuck_posts'])->toBe(1)
        ->and(collect($attention['quotas'])->pluck('source')->all())->toBe(['youtube', 'x'])
        ->and($attention['quotas'][1]['detail'])->toBe('$4.50 left');
});

test('the admin dashboard renders the summary', function () {
    $this->actingAs(admin())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/Index')
            ->has('dashboard.horizon.failed')
            ->has('dashboard.publishing_days', 14)
            ->missing('dashboard.publishing'),
        );
});

test('raises no quota alert while YouTube is under the warning share and X credits are not low', function () {
    QuotaSnapshot::put(QuotaSource::YouTube, ['quotas' => [['metric' => 'youtube.googleapis.com/default', 'usage' => 7900, 'limits' => [['name' => 'defaultPerDayPerProject', 'value' => 10000]]]]]);
    QuotaSnapshot::put(QuotaSource::X, ['credits' => ['total_balance' => BuildDashboard::X_LOW_BALANCE_USD]]);

    expect(BuildDashboard::execute('UTC')['attention']['quotas'])->toBe([]);
});

test('a network with a few failures among many posts does not need attention', function () {
    $now = CarbonImmutable::now('UTC');
    $busy = SocialAccount::factory()->create(['platform' => Platform::X]);

    foreach ([...array_fill(0, BuildDashboard::ALARMING_FAILED_POSTS, 'failed'), ...array_fill(0, 30, 'published')] as $state) {
        channelPostAt($busy, $now->subHour(), $state);
    }

    $dashboard = BuildDashboard::execute('UTC');

    expect($dashboard['last_24h']['failure_rate'])->toBeLessThan(PublishOutcomes::ALARMING_FAILURE_RATE)
        ->and($dashboard['last_24h']['failed'])->toBe(BuildDashboard::ALARMING_FAILED_POSTS)
        ->and($dashboard['attention']['networks'])->toBe([]);
});

test('draws each day\'s publishing and leaves a failure older than 24 hours out', function () {
    $now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($now);
    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);
    channelPostAt($channel, $now->subHour());
    channelPostAt($channel, $now->subHours(25), 'failed');

    $dashboard = BuildDashboard::execute('UTC');

    expect($dashboard['last_24h'])->toBe(['published' => 1, 'failed' => 0, 'failure_rate' => 0.0])
        ->and(collect($dashboard['publishing_days'])->last())->toBe(['date' => $now->toDateString(), 'published' => 1, 'failed' => 0])
        ->and($dashboard['publishing_days'][BuildDashboard::CHART_DAYS - 2])->toBe(['date' => $now->subDay()->toDateString(), 'published' => 0, 'failed' => 1])
        ->and(collect($dashboard['publishing_days'])->first()['date'])->toBe($now->subDays(BuildDashboard::CHART_DAYS - 1)->toDateString());
});

test('a network failing exactly at the alarming share with enough failures needs attention', function () {
    $now = CarbonImmutable::now('UTC');
    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);
    $published = (int) (BuildDashboard::ALARMING_FAILED_POSTS * (100 / PublishOutcomes::ALARMING_FAILURE_RATE - 1));

    foreach ([...array_fill(0, BuildDashboard::ALARMING_FAILED_POSTS, 'failed'), ...array_fill(0, $published, 'published')] as $state) {
        channelPostAt($channel, $now->subHour(), $state);
    }

    $dashboard = BuildDashboard::execute('UTC');

    expect($dashboard['last_24h']['failure_rate'])->toBe(PublishOutcomes::ALARMING_FAILURE_RATE)
        ->and(collect($dashboard['attention']['networks'])->pluck('platform')->all())->toBe(['x']);
});

test('failures the user has to fix never raise a network alarm', function () {
    $now = CarbonImmutable::now('UTC');
    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);

    foreach (range(1, 5) as $ignored) {
        channelPostAt($channel, $now->subHour(), 'failed', ['error_context' => ['category' => ErrorCategory::MediaFormat->value]]);
    }

    expect(BuildDashboard::execute('UTC')['attention']['networks'])->toBe([]);
});

test('flags scheduled posts that never went out and retries long past due', function () {
    $now = CarbonImmutable::now('UTC');
    $channel = SocialAccount::factory()->create();
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $now->subHour()]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $now->subMinutes(2)]);
    $retrying = Post::factory()->forAccount($channel)->create();
    Post::query()->whereKey($retrying->id)->toBase()->update(['publish_status' => PublishStatus::Retrying->value, 'retry_at' => $now->subHour()]);
    $soon = Post::factory()->forAccount($channel)->create();
    Post::query()->whereKey($soon->id)->toBase()->update(['publish_status' => PublishStatus::Retrying->value, 'retry_at' => $now->addMinute()]);

    $attention = BuildDashboard::execute('UTC')['attention'];

    expect($attention['overdue_posts'])->toBe(1)
        ->and($attention['stuck_posts'])->toBe(1);
});

test('counts the jobs that failed in the last 24 hours', function () {
    foreach ([now()->subHour(), now()->subDays(2)] as $failedAt) {
        DB::table('failed_jobs')->insert([
            'uuid' => Str::uuid()->toString(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Exception',
            'failed_at' => $failedAt,
        ]);
    }

    expect(BuildDashboard::execute('UTC')['attention']['failed_jobs'])->toBe(1);
});

test('flags a network losing many channels in 24 hours and the posts due on lost channels', function () {
    $now = CarbonImmutable::now('UTC');

    foreach (range(1, BuildDashboard::ALARMING_LOST_CHANNELS) as $ignored) {
        SocialAccount::factory()->create(['platform' => Platform::LinkedIn, 'status' => Status::TokenExpired, 'disconnected_at' => $now->subHour()]);
    }

    SocialAccount::factory()->create(['platform' => Platform::X, 'status' => Status::Disconnected, 'disconnected_at' => $now->subHour()]);
    $lost = SocialAccount::factory()->create(['platform' => Platform::X, 'status' => Status::Disconnected, 'disconnected_at' => $now->subDays(3)]);
    Post::factory()->forAccount($lost)->scheduled()->create(['scheduled_at' => $now->addHours(2)]);
    Post::factory()->forAccount($lost)->scheduled()->create(['scheduled_at' => $now->addDays(3)]);

    $attention = BuildDashboard::execute('UTC')['attention'];

    expect($attention['lost_channels'])->toBe([['network' => 'linkedin', 'label' => 'LinkedIn', 'count' => BuildDashboard::ALARMING_LOST_CHANNELS]])
        ->and($attention['posts_on_lost_channels'])->toBe(['posts' => 1, 'workspaces' => 1]);
});
