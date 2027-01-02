<?php

declare(strict_types=1);

use App\Enums\Admin\Account\ChurnSignal;
use App\Enums\Admin\Account\RiskLevel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

test('churn signal values are stable', function (): void {
    expect(collect(ChurnSignal::cases())->map->value->all())
        ->toBe(['cancelling', 'past_due', 'dormant', 'posting_paused', 'never_posted', 'no_channels', 'channels_disconnected', 'posting_dropped', 'posts_failing']);
});

test('money already leaving weighs most and a slowdown least', function (): void {
    expect(collect(ChurnSignal::cases())->mapWithKeys(fn (ChurnSignal $signal): array => [$signal->value => $signal->weight()])->all())->toBe([
        'cancelling' => 3,
        'past_due' => 3,
        'dormant' => 2,
        'posting_paused' => 1,
        'never_posted' => 2,
        'no_channels' => 2,
        'channels_disconnected' => 2,
        'posting_dropped' => 1,
        'posts_failing' => 1,
    ]);
});

test('the admin has a label for every churn signal and risk level the server sends', function (): void {
    $labels = File::get(resource_path('js/lib/admin/churnRisk.ts'));

    expect(collect(ChurnSignal::cases())->reject(fn (ChurnSignal $signal): bool => Str::contains($labels, "    {$signal->value}: { label:"))->all())->toBeEmpty()
        ->and(collect(RiskLevel::cases())->reject(fn (RiskLevel $level): bool => Str::contains($labels, "    {$level->value}: { label:"))->all())->toBeEmpty();
});
