<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Social\Meta\PublishingQuota;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Uri;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
});

function dailyLimitQuotaAccount(object $test, Platform $platform): SocialAccount
{
    $factory = match ($platform) {
        Platform::LinkedIn => SocialAccount::factory()->linkedin(),
        Platform::Instagram => SocialAccount::factory()->instagram(),
        Platform::InstagramFacebook => SocialAccount::factory()->state(['platform' => Platform::InstagramFacebook]),
        Platform::Threads => SocialAccount::factory()->threads(),
    };

    return $factory->create(['workspace_id' => $test->workspace->id]);
}

function dailyLimitQuotaPayload(int $total, int $usage): array
{
    return ['data' => [['quota_usage' => $usage, 'config' => ['quota_total' => $total, 'quota_duration' => 86400]]]];
}

test('remaining reads the Instagram quota', function (): void {
    $account = dailyLimitQuotaAccount($this, Platform::Instagram);
    fakePublishingQuota(fn () => Http::response(dailyLimitQuotaPayload(100, 98)));

    expect(app(PublishingQuota::class)->remaining($account))->toBe(2);

    Http::assertSent(fn ($request) => $request['fields'] === 'quota_usage,config' && $request['access_token'] === $account->access_token);
});

test('remaining reads the quota of an Instagram account connected through Facebook on its Graph host', function (): void {
    $account = dailyLimitQuotaAccount($this, Platform::InstagramFacebook);
    fakePublishingQuota(fn () => Http::response(dailyLimitQuotaPayload(100, 40)));

    expect(app(PublishingQuota::class)->remaining($account))->toBe(60);

    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->replaceQuery([])->value() === config('trypost.platforms.instagram-facebook.graph_api')."/{$account->platform_user_id}/content_publishing_limit"
        && $request['access_token'] === $account->access_token);
});

test('remaining reads the Threads quota', function (): void {
    $account = dailyLimitQuotaAccount($this, Platform::Threads);
    fakePublishingQuota(fn () => Http::response(dailyLimitQuotaPayload(250, 250)));

    expect(app(PublishingQuota::class)->remaining($account))->toBe(0);
});

test('a failed read returns null', function (callable $fake): void {
    $account = dailyLimitQuotaAccount($this, Platform::Instagram);
    fakePublishingQuota($fake);

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
})->with([
    'http error' => fn () => fn () => Http::response(['error' => 'nope'], Response::HTTP_INTERNAL_SERVER_ERROR),
    'missing fields' => fn () => fn () => Http::response(['data' => []]),
    'non numeric' => fn () => fn () => Http::response(['data' => [['quota_usage' => 'x', 'config' => ['quota_total' => 100]]]]),
    'connection failure' => fn () => fn () => throw new ConnectionException('timeout'),
]);

test('a network without a quota returns null without a request', function (): void {
    $account = dailyLimitQuotaAccount($this, Platform::LinkedIn);
    fakePublishingQuota();

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
    Http::assertNothingSent();
});
