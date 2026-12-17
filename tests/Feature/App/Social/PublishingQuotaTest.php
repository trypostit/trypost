<?php

declare(strict_types=1);

use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Social\Meta\PublishingQuota;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
});

function dailyLimitQuotaAccount(object $test, string $state): SocialAccount
{
    return SocialAccount::factory()->{$state}()->create(['workspace_id' => $test->workspace->id]);
}

function dailyLimitQuotaPayload(int $total, int $usage): array
{
    return ['data' => [['quota_usage' => $usage, 'config' => ['quota_total' => $total, 'quota_duration' => 86400]]]];
}

test('remaining reads the Instagram quota', function () {
    $account = dailyLimitQuotaAccount($this, 'instagram');
    fakePublishingQuota(fn () => Http::response(dailyLimitQuotaPayload(100, 98)));

    expect(app(PublishingQuota::class)->remaining($account))->toBe(2);

    Http::assertSent(fn ($request) => $request['fields'] === 'quota_usage,config' && $request['access_token'] === $account->access_token);
});

test('remaining reads the Threads quota', function () {
    $account = dailyLimitQuotaAccount($this, 'threads');
    fakePublishingQuota(fn () => Http::response(dailyLimitQuotaPayload(250, 250)));

    expect(app(PublishingQuota::class)->remaining($account))->toBe(0);
});

test('a failed read returns null', function (callable $fake) {
    $account = dailyLimitQuotaAccount($this, 'instagram');
    fakePublishingQuota($fake);

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
})->with([
    'http error' => fn () => fn () => Http::response(['error' => 'nope'], 500),
    'missing fields' => fn () => fn () => Http::response(['data' => []]),
    'non numeric' => fn () => fn () => Http::response(['data' => [['quota_usage' => 'x', 'config' => ['quota_total' => 100]]]]),
    'connection failure' => fn () => fn () => throw new ConnectionException('timeout'),
]);

test('a network without a quota returns null without a request', function () {
    $account = dailyLimitQuotaAccount($this, 'linkedin');
    fakePublishingQuota();

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
    Http::assertNothingSent();
});
