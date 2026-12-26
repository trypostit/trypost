<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\AnalyticsPublication;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;

function pinterestChannelStoredByUsername(Status $status = Status::Connected): SocialAccount
{
    return SocialAccount::factory()->pinterest()->create([
        'platform_user_id' => 'pinner',
        'status' => $status,
    ]);
}

function fakePinterestUserAccount(): void
{
    Http::fake([
        config('trypost.platforms.pinterest.api').'/user_account' => Http::response(['id' => '549755885175', 'username' => 'pinner']),
    ]);
}

test('a connected pinterest channel stored by its username moves to its account id, with its analytics', function (): void {
    fakePinterestUserAccount();
    $channel = pinterestChannelStoredByUsername();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'social_account_id' => $channel->id,
        'platform' => Platform::Pinterest,
        'network' => Platform::Pinterest->network(),
        'platform_user_id' => 'pinner',
    ]);

    $this->artisan('social:adopt-pinterest-account-ids')->assertSuccessful();

    expect($channel->fresh()->platform_user_id)->toBe('549755885175')
        ->and($channel->fresh()->status)->toBe(Status::Connected)
        ->and($publication->fresh()->platform_user_id)->toBe('549755885175');
});

test('a pinterest channel stored by its username that is not connected is disconnected with its posts', function (): void {
    Http::fake();
    $channel = pinterestChannelStoredByUsername(Status::Disconnected);
    $post = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addDay()]);

    $this->artisan('social:adopt-pinterest-account-ids')->assertSuccessful();

    expect(SocialAccount::query()->find($channel->id))->toBeNull()
        ->and(Post::query()->find($post->id))->toBeNull();
    Http::assertNothingSent();
});

test('a pinterest channel already on its account id is left alone', function (): void {
    Http::fake();
    $channel = SocialAccount::factory()->pinterest()->create([
        'platform_user_id' => '549755885175',
        'status' => Status::Disconnected,
    ]);

    $this->artisan('social:adopt-pinterest-account-ids')->assertSuccessful();

    expect($channel->fresh()->platform_user_id)->toBe('549755885175');
    Http::assertNothingSent();
});

test('a connected pinterest channel that pinterest does not read keeps its username', function (): void {
    Http::fake([
        config('trypost.platforms.pinterest.api').'/user_account' => Http::response(['message' => 'Unauthorized'], 401),
    ]);
    $channel = pinterestChannelStoredByUsername();

    $this->artisan('social:adopt-pinterest-account-ids')->assertSuccessful();

    expect($channel->fresh()->platform_user_id)->toBe('pinner');
});

test('a connected pinterest channel keeps its username when another channel of the workspace holds the account id', function (): void {
    fakePinterestUserAccount();
    $channel = pinterestChannelStoredByUsername();
    SocialAccount::factory()->pinterest()->create([
        'workspace_id' => $channel->workspace_id,
        'platform_user_id' => '549755885175',
    ]);

    $this->artisan('social:adopt-pinterest-account-ids')->assertSuccessful();

    expect($channel->fresh()->platform_user_id)->toBe('pinner');
});

test('a dry run changes nothing', function (): void {
    Http::fake();
    $connected = pinterestChannelStoredByUsername();
    $disconnected = SocialAccount::factory()->pinterest()->create([
        'platform_user_id' => 'old-pinner',
        'status' => Status::Disconnected,
    ]);
    $requestsBefore = Http::recorded()->count();

    $this->artisan('social:adopt-pinterest-account-ids', ['--dry-run' => true])
        ->expectsOutput('1 connected channel(s) to move to their account id, 1 other channel(s) to disconnect.')
        ->assertSuccessful();

    expect($connected->fresh()->platform_user_id)->toBe('pinner')
        ->and($disconnected->fresh())->not->toBeNull()
        ->and(Http::recorded())->toHaveCount($requestsBefore);
});
