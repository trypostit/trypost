<?php

declare(strict_types=1);

use App\Actions\Admin\Account\CountAccountActivity;
use App\Actions\Admin\BuildDashboard;
use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Dto\Analytics\DateRange;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;

function dailyLimitFailureAt(SocialAccount $channel, CarbonImmutable $at): Post
{
    return channelPostAt($channel, $at, 'failed', ['error_context' => ['category' => ErrorCategory::DailyLimit->value]]);
}

test('network health ignores a daily limit failure', function (): void {
    $now = CarbonImmutable::now('UTC');
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $now->subHour(), 'published');
    channelPostAt($x, $now->subHours(2), 'failed');
    dailyLimitFailureAt($x, $now->subHours(3));

    $health = collect(BuildNetworkHealth::execute())->firstWhere('platform', Platform::X->value);

    expect($health['last_24h'])->toMatchArray(['published' => 1, 'failed' => 1, 'failure_rate' => 50.0])
        ->and($health['last_7d'])->toMatchArray(['published' => 1, 'failed' => 1])
        ->and($health['last_failure_at'])->toBe($now->subHours(2)->toIso8601String());
});

test('network health has no last failure when only the daily limit failed', function (): void {
    $now = CarbonImmutable::now('UTC');
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);
    dailyLimitFailureAt($x, $now->subHour());

    $health = collect(BuildNetworkHealth::execute())->firstWhere('platform', Platform::X->value);

    expect($health['last_failure_at'])->toBeNull()
        ->and($health['last_24h']['failed'])->toBe(0);
});

test('publishing stats leave out a daily limit failure', function (): void {
    $now = CarbonImmutable::now('UTC');
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $now->subHour(), 'published');
    channelPostAt($x, $now->subHours(2), 'failed');
    dailyLimitFailureAt($x, $now->subHours(3));

    $stats = BuildPublishingStats::execute(new DateRange($now->subDays(2), $now));

    expect($stats['totals'])->toMatchArray(['published' => 1, 'failed' => 1])
        ->and(collect($stats['categories'])->pluck('category'))->not->toContain(ErrorCategory::DailyLimit->value)
        ->and(collect($stats['chart']['periods'])->sum('failed'))->toBe(1);
});

test('the dashboard last 24 hours ignore a daily limit failure', function (): void {
    $now = CarbonImmutable::now('UTC');
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $now->subHour(), 'published');
    foreach (range(1, 4) as $minutes) {
        dailyLimitFailureAt($x, $now->subMinutes($minutes));
    }

    $dashboard = BuildDashboard::execute('UTC');

    expect($dashboard['last_24h'])->toMatchArray(['published' => 1, 'failed' => 0])
        ->and($dashboard['attention']['networks'])->toBe([]);
});

test('the account failed count behind the churn risk ignores a daily limit failure', function (): void {
    $now = CarbonImmutable::now('UTC');
    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);
    $accountId = $channel->workspace->account_id;

    channelPostAt($channel, $now->subHour(), 'failed');
    dailyLimitFailureAt($channel, $now->subHours(2));
    dailyLimitFailureAt($channel, $now->subHours(3));

    $activity = CountAccountActivity::execute(new DateRange($now->subDays(2), $now));

    expect($activity->failedBy($accountId))->toBe(1);
});
