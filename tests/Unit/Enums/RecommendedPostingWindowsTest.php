<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;

test('every platform has 24 distinct hour windows per day, one per day in each week-block', function (Platform $platform): void {
    $windows = $platform->recommendedPostingWindows();

    expect($windows)->toHaveCount(168)
        ->and(array_unique(array_map(fn (array $w): string => "{$w[0]}-{$w[1]}", $windows)))->toHaveCount(168);

    foreach ($windows as [$day, $hour]) {
        expect($day)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(6)
            ->and($hour)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(23);
    }

    foreach (array_chunk($windows, 7) as $block) {
        expect(collect($block)->pluck(0)->sort()->values()->all())->toBe([0, 1, 2, 3, 4, 5, 6]);
    }
})->with(Platform::cases());

test('the original ranked windows come before the closest open hours', function (): void {
    $tuesdays = array_column(array_filter(Platform::X->recommendedPostingWindows(), fn (array $window): bool => $window[0] === 2), 1);

    expect(array_slice($tuesdays, 0, 6))->toBe([9, 12, 15, 18, 10, 8]);
});

test('variants share their network windows', function (): void {
    expect(Platform::LinkedInPage->recommendedPostingWindows())->toBe(Platform::LinkedIn->recommendedPostingWindows())
        ->and(Platform::InstagramFacebook->recommendedPostingWindows())->toBe(Platform::Instagram->recommendedPostingWindows());
});
