<?php

declare(strict_types=1);

use App\Console\Commands\Admin\SyncYouTubeQuota;
use App\Enums\Admin\QuotaSource;
use App\Services\Admin\Quota\YouTubeQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\YouTubeQuotaDay;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('admin.quotas.youtube', [
        'enabled' => true,
        'project_id' => 'trypost-test',
        'credentials' => base64_encode('{"type":"service_account"}'),
    ]);
});

test('writes a youtube snapshot summed per quota metric since midnight Pacific', function () {
    $this->travelTo(CarbonImmutable::now('UTC')->startOfDay()->addHours(15));
    $requests = [];

    $this->partialMock(YouTubeQuotaReader::class, function ($mock) use (&$requests) {
        $mock->shouldReceive('fetchTimeSeries')->andReturnUsing(function (array $query) use (&$requests) {
            $requests[] = $query;

            if (str_contains($query['filter'], 'quota/limit')) {
                return [['labels' => ['quota_metric' => 'youtube.googleapis.com/default', 'limit_name' => 'defaultPerDayPerProject'], 'value' => 10000]];
            }

            return [['labels' => ['quota_metric' => 'youtube.googleapis.com/default'], 'value' => 3200]];
        });
    });

    $this->artisan(SyncYouTubeQuota::class)->assertSuccessful();

    $snapshot = QuotaSnapshot::latest(QuotaSource::YouTube);
    $midnightPacific = YouTubeQuotaDay::startsAt();

    expect(data_get($snapshot, 'data.quotas.0'))->toBe([
        'metric' => 'youtube.googleapis.com/default',
        'usage' => 3200,
        'limits' => [['name' => 'defaultPerDayPerProject', 'value' => 10000]],
    ])
        ->and(data_get($snapshot, 'data.since'))->toBe($midnightPacific->toIso8601String())
        ->and($requests[0]['interval.startTime'])->toBe($midnightPacific->format('Y-m-d\TH:i:s\Z'));
});

test('skips youtube when it is off or has no credentials', function (array $settings) {
    Http::fake();
    config()->set('admin.quotas.youtube', [...config('admin.quotas.youtube'), ...$settings]);

    $this->artisan(SyncYouTubeQuota::class)->assertSuccessful();

    Http::assertNothingSent();
    expect(QuotaSnapshot::latest(QuotaSource::YouTube))->toBeNull();
})->with([
    'off' => [['enabled' => false]],
    'no credentials' => [['credentials' => null]],
]);

test('keeps the last youtube snapshot when Google fails', function () {
    QuotaSnapshot::put(QuotaSource::YouTube, ['quotas' => [], 'since' => 'before']);

    $this->partialMock(YouTubeQuotaReader::class, fn ($mock) => $mock
        ->shouldReceive('fetchTimeSeries')->andThrow(new RuntimeException('Google is down')));

    $this->artisan(SyncYouTubeQuota::class)->assertSuccessful();

    expect(data_get(QuotaSnapshot::latest(QuotaSource::YouTube), 'data.since'))->toBe('before');
});

test('reads the youtube quota every hour', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'quotas:sync-youtube'));

    expect($event?->expression)->toBe('0 * * * *');
});
