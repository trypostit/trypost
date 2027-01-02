<?php

declare(strict_types=1);

use App\Actions\SocialAccount\GeneratePostingSchedule;
use App\Enums\SocialAccount\Platform;
use App\Support\RandomMinute;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->app->instance(RandomMinute::class, new class extends RandomMinute
    {
        public function __invoke(): int
        {
            return 17;
        }
    });
});

test('the goal decides how many times are generated', function (int $goal): void {
    $schedule = app(GeneratePostingSchedule::class)->handle(Platform::Instagram, $goal);

    expect($schedule->slotCount())->toBe($goal);
})->with([1, 3, 7, 10, 28, 29, 139, 140]);

test('up to seven posts land on distinct days', function (): void {
    $days = app(GeneratePostingSchedule::class)->handle(Platform::LinkedIn, 7)->days();

    expect(array_map(fn (array $d): int => count($d['times']), $days))->toBe([1, 1, 1, 1, 1, 1, 1]);
});

test('a generated schedule keeps its configured times when the spring-forward week has a collision', function (): void {
    $schedule = app(GeneratePostingSchedule::class)->handle(Platform::Facebook, 140);
    $timezone = 'America/New_York';
    $year = now($timezone)->addYear()->year;
    $springForward = CarbonImmutable::parse("second sunday of march {$year}", $timezone);
    $after = $springForward->subSecond();
    $until = $springForward->addWeek()->subSecond();

    expect($schedule->slotCount())->toBe(140)
        ->and($schedule->slotsBetween($after, $until, $timezone))->toHaveCount(139)
        ->and($schedule->slotsBetween($until, $until->addWeek(), $timezone))->toHaveCount(140);
});

test('times follow the best windows with the random minute', function (): void {
    $windows = Platform::X->recommendedPostingWindows();
    $schedule = app(GeneratePostingSchedule::class)->handle(Platform::X, 3);

    foreach (array_slice($windows, 0, 3) as [$day, $hour]) {
        expect($schedule->days()[$day]['times'])->toContain(sprintf('%02d:17', $hour));
    }
});

test('goals outside 1..140 are clamped', function (): void {
    $action = app(GeneratePostingSchedule::class);

    expect($action->handle(Platform::X, 0)->slotCount())->toBe(1)
        ->and($action->handle(Platform::X, 141)->slotCount())->toBe(140);
});
