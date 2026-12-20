<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Models\Plan;
use Database\Seeders\PlanSeeder;

test('seeder creates the per-channel plan as the only active one', function () {
    $channels = Plan::where('slug', Slug::Channels)->firstOrFail();

    expect($channels->name)->toBe('Socials')
        ->and($channels->workspace_limit)->toBeNull()
        ->and($channels->included_channels)->toBe(5)
        ->and($channels->bills_extra_channels)->toBeTrue()
        ->and($channels->is_archived)->toBeFalse()
        ->and(Plan::active()->pluck('slug')->all())->toBe([Slug::Channels]);
});

test('seeder keeps the legacy plans archived with a 30 channel cap', function (Slug $slug, ?int $workspaceLimit) {
    $legacy = Plan::where('slug', $slug)->firstOrFail();

    expect($legacy->workspace_limit)->toBe($workspaceLimit)
        ->and($legacy->included_channels)->toBe(30)
        ->and($legacy->bills_extra_channels)->toBeFalse()
        ->and($legacy->is_archived)->toBeTrue();
})->with([
    'socials' => [Slug::Socials, 1],
    'workspaces' => [Slug::Workspaces, null],
    'workspace' => [Slug::Workspace, 1],
]);

test('seeder is idempotent', function () {
    $this->seed(PlanSeeder::class);

    expect(Plan::count())->toBe(4);
});
