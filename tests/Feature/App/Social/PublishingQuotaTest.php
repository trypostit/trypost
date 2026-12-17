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

function quotaAccount(object $test, string $state): SocialAccount
{
    return SocialAccount::factory()->{$state}()->create(['workspace_id' => $test->workspace->id]);
}

function quotaPayload(int $total, int $usage): array
{
    return ['data' => [['quota_usage' => $usage, 'config' => ['quota_total' => $total, 'quota_duration' => 86400]]]];
}

test('remaining reads the Instagram quota', function () {
    $account = quotaAccount($this, 'instagram');
    Http::fake([
        $account->platform->graphApiUrl()."/{$account->platform_user_id}/content_publishing_limit*" => Http::response(quotaPayload(100, 98)),
    ]);

    expect(app(PublishingQuota::class)->remaining($account))->toBe(2);

    Http::assertSent(fn ($request) => $request['fields'] === 'quota_usage,config' && $request['access_token'] === $account->access_token);
});

test('remaining reads the Threads quota', function () {
    $account = quotaAccount($this, 'threads');
    Http::fake([
        config('trypost.platforms.threads.graph_api')."/{$account->platform_user_id}/threads_publishing_limit*" => Http::response(quotaPayload(250, 250)),
    ]);

    expect(app(PublishingQuota::class)->remaining($account))->toBe(0);
});

test('a failed read returns null', function (callable $fake) {
    $account = quotaAccount($this, 'instagram');
    Http::fake(['*' => $fake]);

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
})->with([
    'http error' => fn () => Http::response(['error' => 'nope'], 500),
    'missing fields' => fn () => Http::response(['data' => []]),
    'non numeric' => fn () => Http::response(['data' => [['quota_usage' => 'x', 'config' => ['quota_total' => 100]]]]),
    'connection failure' => fn () => fn () => throw new ConnectionException('timeout'),
]);

test('a network without a quota returns null without a request', function () {
    $account = quotaAccount($this, 'linkedin');
    Http::fake();

    expect(app(PublishingQuota::class)->remaining($account))->toBeNull();
    Http::assertNothingSent();
});
