<?php

declare(strict_types=1);

use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\SocialAccount\NetworkAlreadyConnectedException;
use App\Jobs\PostHog\TrackSocialAccountConnected;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    $this->admin = User::factory()->create(['timezone' => 'America/Sao_Paulo']);
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->admin->account_id,
        'user_id' => $this->admin->id,
    ]);
    $this->workspace->members()->attach($this->admin->id, membershipPivot('admin'));
    $this->admin->update(['current_workspace_id' => $this->workspace->id]);
    $this->link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);
});

function fakeYouTubeChannels(array $channelIds): void
{
    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google_user_123');
    $socialiteUser->token = 'client-access-token';
    $socialiteUser->refreshToken = 'client-refresh-token';
    $socialiteUser->expiresIn = 3600;

    Socialite::shouldReceive('driver')->with('google')->andReturn(Mockery::mock(['user' => $socialiteUser]));

    Http::fake([
        config('trypost.platforms.youtube.data_api').'/channels*' => Http::response([
            'items' => array_map(fn (string $id): array => [
                'id' => $id,
                'snippet' => ['title' => "Channel {$id}", 'customUrl' => "@{$id}", 'thumbnails' => ['default' => ['url' => null]]],
                'statistics' => ['subscriberCount' => 10],
            ], $channelIds),
        ]),
    ]);
}

it('connects a youtube channel through a link as a guest', function () {
    Bus::fake([TrackSocialAccountConnected::class]);
    startShareLinkConnect($this->link, Platform::YouTube);
    fakeYouTubeChannels(['UC_client']);

    $this->get(route('app.social.youtube.callback'))->assertRedirect(route('app.social.connect.show', Platform::YouTube));
    $this->get(route('app.social.connect.show', Platform::YouTube))->assertOk();

    finishSocialConnect(Platform::YouTube)->assertRedirect(route('share.show', $this->link->token));

    $account = SocialAccount::query()->where('platform_user_id', 'UC_client')->sole();

    expect($account->workspace_id)->toBe($this->workspace->id)
        ->and($account->share_link_id)->toBe($this->link->id)
        ->and($account->timezone)->toBe('America/Sao_Paulo')
        ->and(session("share_links.{$this->link->id}.connected"))->toBe([$account->id])
        ->and($this->link->fresh()->isUsable())->toBeTrue();
});

it('connects into the link workspace for a logged-in visitor', function () {
    $visitor = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $otherWorkspace = Workspace::factory()->create(['account_id' => $visitor->account_id, 'user_id' => $visitor->id]);
    $otherWorkspace->members()->attach($visitor->id, membershipPivot('admin'));
    $visitor->update(['current_workspace_id' => $otherWorkspace->id]);

    $this->actingAs($visitor);
    startShareLinkConnect($this->link, Platform::YouTube);
    fakeYouTubeChannels(['UC_client']);

    $this->get(route('app.social.youtube.callback'));
    finishSocialConnect(Platform::YouTube)->assertRedirect(route('share.show', $this->link->token));

    $account = SocialAccount::query()->where('platform_user_id', 'UC_client')->sole();

    expect($account->workspace_id)->toBe($this->workspace->id)
        ->and($account->timezone)->toBe('America/Sao_Paulo')
        ->and($otherWorkspace->socialAccounts()->count())->toBe(0);
});

it('never updates an existing channel through a link', function () {
    $existing = SocialAccount::factory()->for($this->workspace)->create([
        'platform' => Platform::YouTube,
        'platform_user_id' => 'UC_existing',
        'access_token' => 'agency-token',
    ]);

    startShareLinkConnect($this->link, Platform::YouTube);
    fakeYouTubeChannels(['UC_existing']);
    $this->get(route('app.social.youtube.callback'));

    expect(PendingConnection::current()->lockedIdentityKeys())->toBe(['youtube:UC_existing']);

    finishSocialConnect(Platform::YouTube, ['youtube:UC_existing'])->assertSessionHasErrors('identities.0');

    expect($existing->fresh()->access_token)->toBe('agency-token')
        ->and($existing->fresh()->share_link_id)->toBeNull();
});

it('stores nothing when the link died during consent', function () {
    startShareLinkConnect($this->link, Platform::YouTube);
    RevokeShareLink::execute($this->link);
    fakeYouTubeChannels(['UC_client']);

    $this->get(route('app.social.youtube.callback'))->assertRedirect(route('app.social.connect.show', Platform::YouTube));

    expect(socialConnectFailure())->toBe('workspace_not_found')
        ->and(SocialAccount::query()->count())->toBe(0);
});

it('stores nothing when the link expires before finishing', function () {
    $this->link->update(['expires_at' => now()->addMinutes(5)]);
    startShareLinkConnect($this->link, Platform::YouTube);
    fakeYouTubeChannels(['UC_client']);
    $this->get(route('app.social.youtube.callback'));

    $this->travelTo($this->link->expires_at);

    finishSocialConnect(Platform::YouTube);

    expect(socialConnectFailure())->toBe('workspace_not_found')
        ->and(SocialAccount::query()->count())->toBe(0);
});

it('sends the client back to the link from the confirmation page', function () {
    startShareLinkConnect($this->link, Platform::YouTube);
    fakeYouTubeChannels(['UC_client']);
    $this->get(route('app.social.youtube.callback'));

    $this->get(route('app.social.connect.show', Platform::YouTube))
        ->assertInertia(fn ($page) => $page
            ->where('backUrl', $this->link->url())
            ->where('shareWorkspace', $this->workspace->name)
            ->where('tracking', false)
            ->where('switchUrl', route('share.connect', ['token' => $this->link->token, 'platform' => 'youtube', 'switch' => '1'])));
});

it('keeps tracking and names no workspace on an admin connection', function () {
    $this->actingAs($this->admin);
    startSocialConnect($this->workspace, Platform::YouTube);
    fakeYouTubeChannels(['UC_agency']);
    $this->get(route('app.social.youtube.callback'));

    $this->get(route('app.social.connect.show', Platform::YouTube))
        ->assertInertia(fn ($page) => $page->where('shareWorkspace', null)->missing('tracking'));
});

it('keeps refusing guests without a link', function () {
    startSocialConnect($this->workspace, Platform::YouTube);

    $this->get(route('app.social.youtube.callback'))->assertRedirect(route('login'));
    $this->get(route('app.social.connect.show', Platform::YouTube))->assertRedirect(route('login'));
    $this->post(route('app.social.connect.finish', Platform::YouTube))->assertRedirect(route('login'));
});

it('lets a guest reach the callback of every redirect network a link started', function (Platform $platform) {
    startShareLinkConnect($this->link, $platform);
    session(['mastodon_instance' => 'https://mastodon.example']);

    $network = str_replace('_', '-', $platform->value);

    $this->get(route("app.social.{$network}.callback", ['error' => 'access_denied']))
        ->assertRedirect(route('app.social.connect.show', $platform));

    expect(socialConnectFailure())->toBe('cancelled');
})->with([
    Platform::LinkedIn, Platform::X, Platform::TikTok, Platform::YouTube, Platform::Facebook,
    Platform::Instagram, Platform::InstagramFacebook, Platform::Threads, Platform::Pinterest,
    Platform::Mastodon, Platform::Discord, Platform::GoogleBusiness,
]);

it('refuses through a link an instagram account already connected by the other method', function () {
    $existing = SocialAccount::factory()->for($this->workspace)->create([
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => '17841400000000001',
        'access_token' => 'agency-token',
    ]);

    expect(fn () => SocialAccount::connectIdentity(
        $this->workspace,
        Platform::Instagram,
        'app-scoped-id',
        ['access_token' => 'client-token', 'meta' => ['ig_user_id' => '17841400000000001']],
        null,
        $this->link,
    ))->toThrow(NetworkAlreadyConnectedException::class);

    expect($this->workspace->socialAccounts()->count())->toBe(1)
        ->and($existing->fresh()->access_token)->toBe('agency-token');
});
