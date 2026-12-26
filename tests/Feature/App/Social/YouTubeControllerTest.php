<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\RevokeGoogleGrant;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\GoogleGrantUsage;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
});

test('youtube authorize url offers the account chooser', function (): void {
    $response = $this->actingAs($this->user)->get(route('app.social.youtube.connect'));

    expect(urldecode((string) $response->headers->get('Location')))
        ->toStartWith('https://accounts.google.com/')
        ->toContain('prompt=select_account consent');
});

test('youtube connect redirects to oauth provider', function (): void {
    $driverMock = Mockery::mock();
    $driverMock->shouldReceive('scopes')->andReturnSelf();
    $driverMock->shouldReceive('with')->with([
        'access_type' => 'offline',
        'prompt' => 'select_account consent',
    ])->once()->andReturnSelf();
    $driverMock->shouldReceive('redirect')->andReturn(Mockery::mock([
        'getTargetUrl' => 'https://accounts.google.com/o/oauth2/v2/auth?test=1',
    ]));

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn($driverMock);

    $response = $this->actingAs($this->user)
        ->get(route('app.social.youtube.connect'));

    $response->assertRedirect('https://accounts.google.com/o/oauth2/v2/auth?test=1');

    expect(PendingConnection::current()?->workspaceId())->toBe($this->workspace->id);
});

test('youtube oauth callback creates account with single channel', function (): void {
    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock([
            'user' => $socialiteUser,
        ]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_channel_123',
                    'snippet' => [
                        'title' => 'My YouTube Channel',
                        'description' => 'Channel description',
                        'customUrl' => '@mychannel',
                        'thumbnails' => [
                            'default' => ['url' => null],
                        ],
                    ],
                    'statistics' => [
                        'subscriberCount' => 1000,
                    ],
                ],
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    $response->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    finishSocialConnect(Platform::YouTube)->assertRedirect();

    $this->assertDatabaseHas('social_accounts', [
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::YouTube->value,
        'platform_user_id' => 'UC_channel_123',
        'username' => 'mychannel',
        'display_name' => 'My YouTube Channel',
        'status' => Status::Connected->value,
    ]);
    expect(data_get($this->workspace->socialAccounts()->sole()->meta, 'google_user_id'))->toBe('google_user_123');
});

test('youtube offers every channel google returns and connects the one picked', function (): void {
    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock([
            'user' => $socialiteUser,
        ]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_channel_1',
                    'snippet' => [
                        'title' => 'Channel 1',
                        'customUrl' => '@channel1',
                        'thumbnails' => ['default' => ['url' => null]],
                    ],
                    'statistics' => ['subscriberCount' => 500],
                ],
                [
                    'id' => 'UC_channel_2',
                    'snippet' => [
                        'title' => 'Channel 2',
                        'customUrl' => '@channel2',
                        'thumbnails' => ['default' => ['url' => null]],
                    ],
                    'statistics' => ['subscriberCount' => 1000],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.youtube.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(PendingConnection::current()->identityKeys())->toBe(['youtube:UC_channel_1', 'youtube:UC_channel_2']);

    finishSocialConnect(Platform::YouTube, ['youtube:UC_channel_2'])->assertRedirect();

    expect($this->workspace->socialAccounts()->where('platform', Platform::YouTube)->pluck('platform_user_id')->all())->toBe(['UC_channel_2']);
});

test('youtube callback fails when no channels found', function (): void {
    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock([
            'user' => $socialiteUser,
        ]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    $response->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(socialConnectFailure())->toBe('no_youtube_channels');
});

test('the youtube callback marks the google user as connecting before reading its channels', function (): void {
    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock([
            'user' => $socialiteUser,
        ]));

    Http::fake([
        config('trypost.platforms.youtube.data_api').'/channels*' => Http::response([], 500),
    ]);

    $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    expect(GoogleGrantUsage::isPending('google_user_123'))->toBeTrue();
});

test('youtube callback fails with expired session', function (): void {
    // No session data - simulating expired session

    $response = $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    $response->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(socialConnectFailure())->toBeNull();
});

test('user can connect multiple youtube accounts', function (): void {

    SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
    ]);

    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_456');
    $socialiteUser->token = 'new-access-token';
    $socialiteUser->refreshToken = 'new-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock([
            'user' => $socialiteUser,
        ]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_another_channel',
                    'snippet' => [
                        'title' => 'Another Channel',
                        'customUrl' => '@anotherchannel',
                        'thumbnails' => ['default' => ['url' => null]],
                    ],
                    'statistics' => ['subscriberCount' => 500],
                ],
            ],
        ], 200),
    ]);

    $response = $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    $response->assertRedirect(route('app.social.connect.show', Platform::YouTube));
    finishSocialConnect(Platform::YouTube)->assertRedirect();

    expect($this->workspace->socialAccounts()->where('platform', Platform::YouTube)->count())->toBe(2);
});

test('youtube callback handles oauth errors gracefully', function (): void {
    startSocialConnect($this->workspace->id, Platform::YouTube);

    $mock = Mockery::mock();
    $mock->shouldReceive('user')->andThrow(new Exception('OAuth error'));

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn($mock);

    $response = $this->actingAs($this->user)->get(route('app.social.youtube.callback'));

    $response->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(socialConnectFailure())->toBe('error_connecting');
});

function reconnectYouTubeChannel(User $user, Workspace $workspace, SocialAccount $reconnect): void
{
    startSocialConnect($workspace->id, Platform::YouTube, $reconnect->id);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'fresh-access-token';
    $socialiteUser->refreshToken = 'fresh-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')->with('google')->andReturn(Mockery::mock(['user' => $socialiteUser]));

    Http::fake([
        config('trypost.platforms.youtube.data_api').'/channels*' => Http::response(['items' => [[
            'id' => 'UC_channel_123',
            'snippet' => ['title' => 'My YouTube Channel', 'customUrl' => '@mychannel', 'thumbnails' => ['default' => ['url' => null]]],
            'statistics' => ['subscriberCount' => 1000],
        ]]], 200),
    ]);

    test()->actingAs($user)->get(route('app.social.youtube.callback'));
    finishSocialConnect(Platform::YouTube)->assertRedirect();
}

test('reconnecting a youtube channel with another google account queues the revoke of the account it leaves', function (): void {
    Queue::fake([RevokeGoogleGrant::class]);
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'refresh_token' => 'old-refresh',
        'meta' => ['google_user_id' => 'old-google-user'],
    ]);

    reconnectYouTubeChannel($this->user, $this->workspace, $account);

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->googleUserId === 'old-google-user'
        && $job->token === 'old-refresh');
});

test('reconnecting a youtube channel with the same google account revokes nothing', function (): void {
    Queue::fake([RevokeGoogleGrant::class]);
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'meta' => ['google_user_id' => 'google_user_123'],
    ]);

    reconnectYouTubeChannel($this->user, $this->workspace, $account);

    Queue::assertNotPushed(RevokeGoogleGrant::class);
});

test('reconnecting a youtube channel deletes the photo it replaces', function (): void {
    Storage::fake();
    Storage::put('avatars/old.jpg', 'image');
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'avatar_url' => 'avatars/old.jpg',
        'meta' => [],
    ]);

    reconnectYouTubeChannel($this->user, $this->workspace, $account);

    Storage::assertMissing('avatars/old.jpg');
    expect($account->fresh()->getRawOriginal('avatar_url'))->toBeNull();
});

test('reconnecting a youtube channel keeps the old photo while a post still shows it', function (): void {
    Storage::fake();
    Storage::put('avatars/old.jpg', 'image');
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'avatar_url' => 'avatars/old.jpg',
        'meta' => [],
    ]);
    Post::factory()->forAccount($account)->published()->create(['platform_avatar' => 'avatars/old.jpg']);

    reconnectYouTubeChannel($this->user, $this->workspace, $account);

    Storage::assertExists('avatars/old.jpg');
});

test('youtube reconnect keeps the original card for a single channel', function (): void {
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'username' => 'old',
        'access_token' => 'expired-token',
        'meta' => [],
    ]);

    startSocialConnect($this->workspace->id, Platform::YouTube, $account->id);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'fresh-access-token';
    $socialiteUser->refreshToken = 'fresh-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock(['user' => $socialiteUser]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_channel_123',
                    'snippet' => [
                        'title' => 'My YouTube Channel',
                        'customUrl' => '@mychannel',
                        'thumbnails' => ['default' => ['url' => null]],
                    ],
                    'statistics' => ['subscriberCount' => 1000],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.youtube.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    finishSocialConnect(Platform::YouTube)->assertRedirect();

    expect($this->workspace->socialAccounts()->where('platform', Platform::YouTube)->count())->toBe(1)
        ->and($account->fresh()->access_token)->toBe('fresh-access-token')
        ->and($account->fresh()->username)->toBe('mychannel')
        ->and(data_get($account->fresh()->meta, 'google_user_id'))->toBe('google_user_123');
});

test('youtube reconnect shows channel_not_found when the channel is missing', function (): void {
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_missing',
    ]);

    startSocialConnect($this->workspace->id, Platform::YouTube, $account->id);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock(['user' => $socialiteUser]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_other',
                    'snippet' => [
                        'title' => 'Other Channel',
                        'customUrl' => '@other',
                        'thumbnails' => ['default' => ['url' => null]],
                    ],
                    'statistics' => ['subscriberCount' => 1],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.youtube.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(socialConnectFailure())->toBe('channel_not_found');
});

test('youtube reconnect narrows a multi channel response to its own card', function (): void {
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_target',
        'username' => 'stale',
        'access_token' => 'expired-token',
    ]);

    startSocialConnect($this->workspace->id, Platform::YouTube, $account->id);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'fresh-access-token';
    $socialiteUser->refreshToken = 'fresh-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock(['user' => $socialiteUser]));

    // The reconnect target is deliberately NOT first: without the reconnect
    // filter the callback would connect UC_other.
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_other',
                    'snippet' => ['title' => 'Other', 'customUrl' => '@other', 'thumbnails' => ['default' => ['url' => null]]],
                    'statistics' => ['subscriberCount' => 5],
                ],
                [
                    'id' => 'UC_target',
                    'snippet' => ['title' => 'Target', 'customUrl' => '@target', 'thumbnails' => ['default' => ['url' => null]]],
                    'statistics' => ['subscriberCount' => 10],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.youtube.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    finishSocialConnect(Platform::YouTube)->assertRedirect();

    expect($account->fresh()->platform_user_id)->toBe('UC_target')
        ->and($account->fresh()->access_token)->toBe('fresh-access-token')
        ->and($this->workspace->socialAccounts()->where('platform_user_id', 'UC_other')->exists())->toBeFalse();
});

test('youtube skips an already connected channel and takes the next one', function (): void {

    SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_taken',
    ]);

    startSocialConnect($this->workspace->id, Platform::YouTube);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'test-access-token';
    $socialiteUser->refreshToken = 'test-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn(Mockery::mock(['user' => $socialiteUser]));

    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [
                [
                    'id' => 'UC_taken',
                    'snippet' => ['title' => 'Taken', 'customUrl' => '@taken', 'thumbnails' => ['default' => ['url' => null]]],
                    'statistics' => ['subscriberCount' => 5],
                ],
                [
                    'id' => 'UC_free',
                    'snippet' => ['title' => 'Free', 'customUrl' => '@free', 'thumbnails' => ['default' => ['url' => null]]],
                    'statistics' => ['subscriberCount' => 10],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.youtube.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    finishSocialConnect(Platform::YouTube)->assertRedirect();

    expect($this->workspace->socialAccounts()->where('platform', Platform::YouTube)->pluck('platform_user_id')->sort()->values()->all())
        ->toBe(['UC_free', 'UC_taken']);
});
