<?php

declare(strict_types=1);

use App\Actions\Workspace\PurgeWorkspace;
use App\Enums\SocialAccount\Platform;
use App\Jobs\RevokeGoogleGrant;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake([RevokeGoogleGrant::class]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

function youtubeChannelIn(Workspace $workspace, array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->youtube()->create([
        'workspace_id' => $workspace->id,
        'platform_user_id' => 'UC-channel',
        'refresh_token' => 'refresh-secret',
        'meta' => ['google_user_id' => 'google-user'],
        ...$attributes,
    ]);
}

/**
 * @return array{publication: AnalyticsPublication, snapshot: AnalyticsAccountDailySnapshot, state: AnalyticsSyncState}
 */
function storedAnalyticsOf(Workspace $workspace, Platform $platform, string $platformUserId, ?SocialAccount $account = null): array
{
    $identity = [
        'workspace_id' => $workspace->id,
        'social_account_id' => $account?->id,
        'network' => $platform->network(),
        'platform_user_id' => $platformUserId,
    ];

    return [
        'publication' => AnalyticsPublication::factory()->create([...$identity, 'platform' => $platform]),
        'snapshot' => AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'platform' => $platform]),
        'state' => AnalyticsSyncState::factory()->create([...$identity, 'social_account_id' => $account?->id ?? SocialAccount::factory()]),
    ];
}

test('disconnecting a youtube channel deletes its stored youtube data', function (): void {
    $channel = youtubeChannelIn($this->workspace);
    $stored = storedAnalyticsOf($this->workspace, Platform::YouTube, 'UC-channel', $channel);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    $this->assertDatabaseMissing('analytics_publications', ['id' => $stored['publication']->id]);
    $this->assertDatabaseMissing('analytics_account_daily_snapshots', ['id' => $stored['snapshot']->id]);
    $this->assertDatabaseMissing('analytics_sync_states', ['id' => $stored['state']->id]);
});

test('disconnecting a youtube channel keeps the stored data of another network and of the same channel in another workspace', function (): void {
    $channel = youtubeChannelIn($this->workspace);
    $otherNetwork = storedAnalyticsOf($this->workspace, Platform::Instagram, 'UC-channel');
    $otherWorkspace = storedAnalyticsOf(Workspace::factory()->create(), Platform::YouTube, 'UC-channel');

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    foreach ([$otherNetwork, $otherWorkspace] as $stored) {
        $this->assertDatabaseHas('analytics_publications', ['id' => $stored['publication']->id]);
        $this->assertDatabaseHas('analytics_account_daily_snapshots', ['id' => $stored['snapshot']->id]);
        $this->assertDatabaseHas('analytics_sync_states', ['id' => $stored['state']->id]);
    }
});

test('disconnecting a youtube channel deletes its avatar file and its uploads playlist', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    Cache::put("analytics:youtube-uploads:{$channel->id}:UC-channel", 'UU-channel');

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Storage::assertMissing('avatars/channel.jpg');
    expect(Cache::has("analytics:youtube-uploads:{$channel->id}:UC-channel"))->toBeFalse();
});

test('disconnecting a youtube channel deletes the avatar files its older posts still show', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    Storage::put('avatars/channel-before-reconnect.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    $post = Post::factory()->forAccount($channel)->published()->create(['platform_avatar' => 'avatars/channel-before-reconnect.jpg']);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Storage::assertMissing('avatars/channel-before-reconnect.jpg');
    Storage::assertMissing('avatars/channel.jpg');
});

test('disconnecting a youtube channel keeps an avatar file another channel stores', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    youtubeChannelIn(Workspace::factory()->create(), ['avatar_url' => 'avatars/channel.jpg']);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Storage::assertExists('avatars/channel.jpg');
});

test('disconnecting a youtube channel queues the revocation of its google grant', function (): void {
    $channel = youtubeChannelIn($this->workspace);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->platform === Platform::YouTube
        && $job->googleUserId === 'google-user'
        && $job->token === 'refresh-secret');
    expect(new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->toBeInstanceOf(ShouldBeEncrypted::class);
});

test('a youtube disconnect that fails revokes nothing and keeps the stored data', function (): void {
    $channel = youtubeChannelIn($this->workspace);
    ['publication' => $publication] = storedAnalyticsOf($this->workspace, Platform::YouTube, 'UC-channel', $channel);
    app()->forgetInstance('queue');
    Queue::clearResolvedInstance('queue');
    Http::fake();
    SocialAccount::deleting(fn () => throw new RuntimeException('database down'));

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertServerError();

    Http::assertNotSent(fn (Request $request): bool => Str::endsWith($request->url(), '/revoke'));
    $this->assertModelExists($channel);
    $this->assertModelExists($publication);
});

test('a youtube disconnect that fails keeps the avatar file', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    SocialAccount::deleting(fn () => throw new RuntimeException('database down'));

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertServerError();

    Storage::assertExists('avatars/channel.jpg');
    expect($channel->fresh()->getRawOriginal('avatar_url'))->toBe('avatars/channel.jpg');
});

test('disconnecting a youtube channel keeps an avatar file a post of another channel still shows', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    Post::factory()->forAccount(SocialAccount::factory()->create(['workspace_id' => $this->workspace->id]))->create(['platform_avatar' => 'avatars/channel.jpg']);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Storage::assertExists('avatars/channel.jpg');
});

test('channels of one google account disconnected one by one revoke the grant only with the last', function (): void {
    Http::fake([config('trypost.platforms.youtube.oauth_api').'/revoke' => Http::response()]);
    $channels = collect(['UC-one', 'UC-two', 'UC-three'])
        ->map(fn (string $channelId): SocialAccount => youtubeChannelIn($this->workspace, ['platform_user_id' => $channelId]));
    $revokes = fn (): int => Http::recorded(fn (Request $request): bool => $request->url() === config('trypost.platforms.youtube.oauth_api').'/revoke')->count();

    $revokesAfterEach = $channels->map(function (SocialAccount $channel) use ($revokes): int {
        $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();
        Queue::pushed(RevokeGoogleGrant::class)->last()->handle();

        return $revokes();
    });

    expect($revokesAfterEach->all())->toBe([0, 0, 1]);
});

test('disconnecting a google business channel queues the revocation of its google grant', function (): void {
    $channel = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::GoogleBusiness,
        'refresh_token' => 'business-refresh',
        'meta' => ['google_user_id' => 'google-user'],
    ]);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->platform === Platform::GoogleBusiness
        && $job->token === 'business-refresh');
});

test('disconnecting a channel of another network revokes nothing', function (): void {
    $channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);

    $this->actingAs($this->user)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Queue::assertNotPushed(RevokeGoogleGrant::class);
});

test('deleting a workspace deletes its youtube data and revokes its youtube and google business grants', function (): void {
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelIn($this->workspace, ['avatar_url' => 'avatars/channel.jpg']);
    $stored = storedAnalyticsOf($this->workspace, Platform::YouTube, 'UC-channel', $channel);
    SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::GoogleBusiness,
        'refresh_token' => 'business-secret',
        'meta' => ['google_user_id' => 'business-user'],
    ]);

    DB::transaction(fn () => PurgeWorkspace::execute($this->workspace));

    $this->assertDatabaseMissing('analytics_publications', ['id' => $stored['publication']->id]);
    Storage::assertMissing('avatars/channel.jpg');
    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->googleUserId === 'google-user');
    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->platform === Platform::GoogleBusiness
        && $job->googleUserId === 'business-user');
});

test('deleting the account owner deletes the youtube data of their workspaces and revokes the grant', function (): void {
    $channel = youtubeChannelIn($this->workspace);
    $stored = storedAnalyticsOf($this->workspace, Platform::YouTube, 'UC-channel', $channel);

    $this->actingAs($this->user)->delete(route('app.profile.destroy'), ['password' => 'password'])->assertRedirect(route('login'));

    expect($this->user->fresh())->toBeNull();
    $this->assertDatabaseMissing('analytics_publications', ['id' => $stored['publication']->id]);
    $this->assertDatabaseMissing('analytics_account_daily_snapshots', ['id' => $stored['snapshot']->id]);
    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->googleUserId === 'google-user'
        && $job->token === 'refresh-secret');
});
