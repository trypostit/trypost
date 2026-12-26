<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Models\Plan;
use Database\Seeders\PlanSeeder;

test('seeder creates the per-channel plan as the only active one', function (): void {
    $channels = Plan::where('slug', Slug::Channels)->firstOrFail();

    expect($channels->name)->toBe('Socials')
        ->and($channels->included_channels)->toBe(5)
        ->and($channels->bills_extra_channels)->toBeTrue()
        ->and($channels->is_archived)->toBeFalse()
        ->and(Plan::active()->pluck('slug')->all())->toBe([Slug::Channels]);
});

test('seeder keeps the legacy plans archived with a 30 channel cap', function (Slug $slug): void {
    $legacy = Plan::where('slug', $slug)->firstOrFail();

    expect($legacy->included_channels)->toBe(30)
        ->and($legacy->bills_extra_channels)->toBeFalse()
        ->and($legacy->is_archived)->toBeTrue();
})->with([
    'socials' => [Slug::Socials],
    'workspaces' => [Slug::Workspaces],
    'workspace' => [Slug::Workspace],
]);

test('seeder is idempotent', function (): void {
    $this->seed(PlanSeeder::class);

    expect(Plan::count())->toBe(4);
});
