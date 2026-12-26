<?php

declare(strict_types=1);

use App\Actions\Admin\SocialAccount\BuildChannelGrowth;
use App\Dto\Analytics\DateRange;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

test('counts the channels connected per day and network', function (): void {
    $today = CarbonImmutable::now('UTC')->startOfDay();

    SocialAccount::factory()->create(['platform' => Platform::LinkedIn, 'created_at' => $today->addHour()]);
    SocialAccount::factory()->create(['platform' => Platform::LinkedInPage, 'created_at' => $today->addHours(2)]);
    SocialAccount::factory()->create(['platform' => Platform::X, 'created_at' => $today->subDay()->addHour()]);
    SocialAccount::factory()->create(['platform' => Platform::X, 'created_at' => $today->subDays(10)]);

    $growth = BuildChannelGrowth::execute(new DateRange(CarbonImmutable::parse($today->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($growth['days'])->toHaveCount(7)
        ->and($growth['new_in_range'])->toBe(3)
        ->and($growth['by_network']['linkedin'][6])->toBe(2)
        ->and($growth['by_network']['x'][5])->toBe(1)
        ->and($growth['total_now'])->toBe(4)
        ->and($growth['total_by_day'])->toBe([1, 1, 1, 1, 1, 2, 4]);
});

test('counts a channel on the day it was connected in the viewer\'s zone', function (): void {
    $today = CarbonImmutable::now('UTC')->startOfDay();
    SocialAccount::factory()->create(['platform' => Platform::X, 'created_at' => $today->addHour()]);

    $saoPaulo = BuildChannelGrowth::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'));
    $utc = BuildChannelGrowth::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'));

    expect($saoPaulo['by_network']['x'])->toBe([1, 0])
        ->and($utc['by_network']['x'])->toBe([0, 1]);
});

test('the networks page takes the Insights range, 30 days by default', function (): void {
    $this->actingAs(admin())
        ->get(route('admin.networks.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/networks/Index')
            ->where('filters.range', '30d')
            ->has('growth.days', 30)
            ->has('networks'),
        );
});
