<?php

declare(strict_types=1);

use App\Console\Commands\Admin\SyncXQuota;
use App\Enums\Admin\QuotaSource;
use App\Support\Admin\Quota\QuotaSnapshot;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('admin.quotas.x', ['enabled' => true, 'bearer_token' => 'x-bearer']);
});

function adminXUsageDay(): string
{
    return now('UTC')->subDay()->toDateString();
}

function adminXGrantExpiry(): string
{
    return now('UTC')->addMonthNoOverflow()->startOfDay()->format('Y-m-d\\TH:i:s\\Z');
}

function adminFakeXUsage(): void
{
    $usageDay = adminXUsageDay();
    $day = "{$usageDay}T00:00:00.000Z";
    $expiry = adminXGrantExpiry();
    $api = config('trypost.platforms.x.api');

    Http::fake([
        "{$api}/usage/credits*" => Http::response(['data' => [
            'total_balance' => 42.5,
            'prepaid_balance' => 40.0,
            'free_balance' => 2.5,
            'free_grants' => [['amount' => 2.5, 'expires_at' => $expiry]],
        ]]),
        "{$api}/usage/tweets?days=90&usage.fields=daily_client_app_usage" => Http::response(['data' => [
            'daily_client_app_usage' => [
                ['client_app_id' => '30232015', 'usage_result_count' => 1, 'usage' => [
                    ['date' => $day, 'usage' => '700'],
                ]],
            ],
        ]]),
        "{$api}/usage/tweets*" => Http::response(['data' => [
            'project_usage' => '1200',
            'project_cap' => '3000000',
            'cap_reset_day' => 12,
            'project_id' => '1234567890',
            'daily_project_usage' => ['project_id' => '1234567890', 'usage' => [
                ['date' => $day, 'usage' => '700'],
            ]],
        ]]),
    ]);
}

test('writes an x snapshot with every field of the credits and usage endpoints', function () {
    adminFakeXUsage();

    $this->artisan(SyncXQuota::class)->assertSuccessful();

    $snapshot = QuotaSnapshot::latest(QuotaSource::X);

    expect(data_get($snapshot, 'data.credits'))->toBe([
        'total_balance' => 42.5,
        'prepaid_balance' => 40.0,
        'free_balance' => 2.5,
        'free_grants' => [['amount' => 2.5, 'expires_at' => adminXGrantExpiry()]],
    ])
        ->and(data_get($snapshot, 'data.usage'))->toBe([
            'project_id' => '1234567890',
            'project_usage' => 1200,
            'project_cap' => 3000000,
            'cap_reset_day' => 12,
            'daily_project_usage' => [['date' => adminXUsageDay(), 'usage' => 700]],
            'daily_client_app_usage' => [['client_app_id' => '30232015', 'usage' => [['date' => adminXUsageDay(), 'usage' => 700]]]],
        ]);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'usage/tweets')
        && $request['usage.fields'] === 'cap_reset_day,daily_project_usage,project_cap,project_id,project_usage');

    Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer x-bearer'));
});

test('keeps the x reading when x fails the per-app usage', function () {
    $api = config('trypost.platforms.x.api');

    Http::fake([
        "{$api}/usage/credits*" => Http::response(['data' => ['total_balance' => 10.0, 'prepaid_balance' => 10.0, 'free_balance' => 0.0, 'free_grants' => []]]),
        "{$api}/usage/tweets?days=90&usage.fields=daily_client_app_usage" => Http::response(['status' => 503], 503),
        "{$api}/usage/tweets*" => Http::response(['data' => ['project_usage' => '5', 'project_cap' => '3000000', 'cap_reset_day' => 14]]),
    ]);

    $this->artisan(SyncXQuota::class)->assertSuccessful();

    $snapshot = QuotaSnapshot::latest(QuotaSource::X);

    expect(data_get($snapshot, 'data.usage.project_usage'))->toBe(5)
        ->and(data_get($snapshot, 'data.usage.daily_client_app_usage'))->toBeNull();
});

test('skips x when it is off or has no bearer token', function (array $settings) {
    Http::fake();
    config()->set('admin.quotas.x', [...config('admin.quotas.x'), ...$settings]);

    $this->artisan(SyncXQuota::class)->assertSuccessful();

    Http::assertNothingSent();
    expect(QuotaSnapshot::latest(QuotaSource::X))->toBeNull();
})->with([
    'off' => [['enabled' => false]],
    'no bearer token' => [['bearer_token' => null]],
]);

test('keeps the last x snapshot when X fails', function () {
    Http::fake(['*' => Http::response(['title' => 'Service Unavailable'], 503)]);
    QuotaSnapshot::put(QuotaSource::X, ['index' => 'before']);

    $this->artisan(SyncXQuota::class)->assertSuccessful();

    expect(data_get(QuotaSnapshot::latest(QuotaSource::X), 'data'))->toBe(['index' => 'before']);
});

test('keeps only the latest reading, no history', function () {
    QuotaSnapshot::put(QuotaSource::X, ['index' => 1]);
    QuotaSnapshot::put(QuotaSource::X, ['index' => 2]);

    expect(data_get(QuotaSnapshot::latest(QuotaSource::X), 'data'))->toBe(['index' => 2]);
});

test('reads the x spend four times a day', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'quotas:sync-x'));

    expect($event?->expression)->toBe('0 */6 * * *');
});
