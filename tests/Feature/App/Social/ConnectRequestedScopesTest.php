<?php

declare(strict_types=1);

use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Features\Inbox;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Inbox\InboxDrivers;
use App\Support\ChannelPermissions;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Laravel\Pennant\Feature;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
});

/**
 * The scopes a connect redirect asks for, however the network separates them.
 *
 * @return list<string>
 */
function connectRedirectScopes(string $location): array
{
    return Str::of((string) Uri::of($location)->query()->get('scope'))
        ->split('/[\s,+]+/')
        ->filter()
        ->values()
        ->all();
}

test('connect asks for required scopes even when the env leaves them out', function (Platform $platform, string $route, array $required, ?string $leftOut = null, array $settings = []): void {
    config(["trypost.platforms.{$platform->value}.scopes" => ['trypost.sentinel'], ...$settings]);

    $scopes = connectRedirectScopes($this->actingAs($this->user)->get(route($route))->headers->get('Location'));

    expect($scopes)->toContain('trypost.sentinel', ...$required);

    if (filled($leftOut)) {
        expect($scopes)->not->toContain($leftOut);
    }
})->with([
    'x' => [Platform::X, 'app.social.x.connect', ['tweet.read', 'tweet.write', 'users.read', 'media.write', 'offline.access']],
    'facebook' => [Platform::Facebook, 'app.social.facebook.connect', ['pages_manage_posts', 'pages_show_list', 'pages_read_engagement'], 'read_insights'],
    'youtube' => [Platform::YouTube, 'app.social.youtube.connect', ['https://www.googleapis.com/auth/youtube.upload', 'https://www.googleapis.com/auth/youtube.readonly'], 'https://www.googleapis.com/auth/yt-analytics.readonly'],
    'pinterest' => [Platform::Pinterest, 'app.social.pinterest.connect', ['pins:write', 'boards:read', 'boards:write', 'user_accounts:read'], 'pins:read'],
    'google business' => [Platform::GoogleBusiness, 'app.social.google-business.connect', ['openid', 'profile', 'https://www.googleapis.com/auth/business.manage'], 'https://www.googleapis.com/auth/userinfo.email'],
    'instagram' => [Platform::Instagram, 'app.social.instagram.connect', ['instagram_business_basic', 'instagram_business_content_publish'], 'instagram_business_manage_insights'],
    'instagram through facebook' => [Platform::InstagramFacebook, 'app.social.instagram-facebook.connect', ['pages_show_list', 'pages_read_engagement', 'instagram_basic', 'instagram_content_publish'], 'instagram_manage_insights'],
    'threads' => [Platform::Threads, 'app.social.threads.connect', ['threads_basic', 'threads_content_publish'], 'threads_manage_insights'],
    'tiktok' => [Platform::TikTok, 'app.social.tiktok.connect', ['user.info.basic', 'video.publish'], 'video.upload'],
    'linkedin profile' => [Platform::LinkedIn, 'app.social.linkedin.connect', ['openid', 'profile', 'email', 'w_member_social'], 'w_organization_social', ['trypost.platforms.linkedin-page.enabled' => false]],
    'linkedin page' => [Platform::LinkedInPage, 'app.social.linkedin.connect', ['openid', 'profile', 'email', 'w_organization_social', 'rw_organization_admin'], 'w_member_social', ['trypost.platforms.linkedin.enabled' => false]],
    'discord' => [Platform::Discord, 'app.social.discord.connect', ['bot', 'identify', 'guilds']],
]);

test('google business asks for its configured scopes and the identity and publishing permissions', function (string $configured, array $expected): void {
    config(['trypost.platforms.google_business.scopes' => data_get(configWith('trypost', ['GOOGLE_BUSINESS_SCOPES' => $configured]), 'platforms.google_business.scopes')]);

    $redirect = $this->actingAs($this->user)->get(route('app.social.google-business.connect'));
    $scopes = connectRedirectScopes($redirect->headers->get('Location'));

    expect($scopes)->toBe($expected);
    expect(PendingConnection::current()->requestedScopes())->toBe($scopes);
})->with([
    'default including email' => ['', ['openid', 'profile', 'email', 'https://www.googleapis.com/auth/userinfo.profile', 'https://www.googleapis.com/auth/userinfo.email', 'https://www.googleapis.com/auth/business.manage']],
    'email and identity scopes omitted' => ['https://www.googleapis.com/auth/business.manage', ['openid', 'https://www.googleapis.com/auth/business.manage', 'profile']],
    'profile alias configured without publishing access' => ['profile', ['openid', 'profile', 'https://www.googleapis.com/auth/business.manage']],
    'profile URL without email' => ['openid https://www.googleapis.com/auth/userinfo.profile', ['openid', 'https://www.googleapis.com/auth/userinfo.profile', 'https://www.googleapis.com/auth/business.manage']],
    'email without profile' => ['email', ['openid', 'email', 'https://www.googleapis.com/auth/business.manage']],
    'email URL without profile' => ['https://www.googleapis.com/auth/userinfo.email', ['openid', 'https://www.googleapis.com/auth/userinfo.email', 'https://www.googleapis.com/auth/business.manage']],
]);

test('connecting a network asks for the scopes of each inbox tab only while that tab is on', function (Platform $platform): void {
    $sharedWithPublishing = [Platform::Mastodon->value => ['read:statuses']];
    $configured = collect(config("trypost.platforms.{$platform->value}.scopes"));
    $first = fn (array $scopes): array => collect($scopes)->map(fn (string|array $scope): string => Arr::first(Arr::wrap($scope)))->all();
    $notAskedOtherwise = fn (array $scopes): array => collect($scopes)->diff($configured)->diff($first(ChannelPermissions::inboxScopes($platform, InboxTab::Comments)))->values()->all();
    $tabScopes = [
        InboxTab::Mentions->value => $notAskedOtherwise($first(ChannelPermissions::inboxScopes($platform, InboxTab::Mentions))),
        InboxTab::Messages->value => $notAskedOtherwise($first(ChannelPermissions::inboxScopes($platform, InboxTab::Messages))),
    ];
    $account = Account::factory()->create();

    expect($configured
        ->intersect([...$first(ChannelPermissions::inboxScopes($platform, InboxTab::Mentions)), ...$first(ChannelPermissions::inboxScopes($platform, InboxTab::Messages))])
        ->diff(data_get($sharedWithPublishing, $platform->value, []))
        ->values()
        ->all())->toBe([]);

    setInboxNetworksEnabled(false);
    expect(collect(ChannelPermissions::scopesForConsent($platform, $account))->intersect([...$notAskedOtherwise($first(ChannelPermissions::inboxScopes($platform, InboxTab::Comments))), ...$tabScopes[InboxTab::Mentions->value], ...$tabScopes[InboxTab::Messages->value]])->values()->all())->toBe([]);

    foreach ($tabScopes as $tab => $scopes) {
        enableInboxOnlyFor($platform, InboxTab::Comments);
        expect(collect(ChannelPermissions::scopesForConsent($platform, $account))->intersect($scopes)->values()->all())->toBe([]);

        enableInboxOnlyFor($platform, InboxTab::from($tab));
        expect(collect($scopes)->diff(ChannelPermissions::scopesForConsent($platform, $account))->values()->all())->toBe([]);
    }
})->with(fn (): array => collect(Platform::cases())
    ->filter(fn (Platform $platform): bool => app(InboxDrivers::class)->supportsPlatform($platform))
    ->mapWithKeys(fn (Platform $platform): array => [$platform->value => [$platform]])
    ->all());

test('connecting x asks for direct messages only while the inbox messages tab is on', function (): void {
    enableInboxOnlyFor(Platform::X, InboxTab::Comments, InboxTab::Mentions);
    $withoutMessages = connectRedirectScopes($this->actingAs($this->user)->get(route('app.social.x.connect'))->headers->get('Location'));

    enableInboxOnlyFor(Platform::X, InboxTab::Messages);
    $withMessages = connectRedirectScopes($this->actingAs($this->user)->get(route('app.social.x.connect'))->headers->get('Location'));

    expect($withoutMessages)->toContain('tweet.read', 'users.read')->not->toContain('dm.read')->not->toContain('dm.write')
        ->and($withMessages)->toContain('dm.read', 'dm.write');
});

test('an account without the inbox flag is asked for no inbox scope when it connects', function (): void {
    setInboxNetworksEnabled(true);
    defineInboxFlag(false);

    $redirect = $this->actingAs($this->user)->get(route('app.social.instagram.connect'));
    $scopes = connectRedirectScopes($redirect->headers->get('Location'));

    expect($scopes)->toBe(ChannelPermissions::requestedScopes(Platform::Instagram))
        ->and($scopes)->toContain('instagram_business_manage_comments')
        ->and($scopes)->not->toContain('instagram_business_manage_messages');
});

test('an account with the inbox flag is asked for the inbox scopes when it connects', function (): void {
    setInboxNetworksEnabled(true);

    $redirect = $this->actingAs($this->user)->get(route('app.social.instagram.connect'));

    expect(connectRedirectScopes($redirect->headers->get('Location')))->toContain('instagram_business_manage_messages');
});

test('without the inbox flag the consent keeps every scope the network asks for', function (Platform $platform): void {
    setInboxNetworksEnabled(true);
    defineInboxFlag(false);

    expect(ChannelPermissions::scopesForConsent($platform, $this->user->account))->toBe(ChannelPermissions::requestedScopes($platform));
})->with([Platform::Instagram, Platform::InstagramFacebook, Platform::Facebook, Platform::Threads, Platform::X]);

test('a self-hosted account with no stored inbox flag is asked for the inbox scopes, a cloud one is not', function (bool $selfHosted, bool $asked): void {
    setInboxNetworksEnabled(true);
    Feature::define(Inbox::class);
    Feature::purge('inbox');
    config()->set('trypost.self_hosted', $selfHosted);
    subscribeAccount($this->user->account);

    $scopes = ChannelPermissions::scopesForConsent(Platform::Instagram, $this->user->account);

    expect(collect($scopes)->contains('instagram_business_manage_messages'))->toBe($asked)
        ->and(DB::table('feature_flags')->where('name', 'inbox')->exists())->toBe(! $selfHosted);
})->with([
    'self-hosted' => [true, true],
    'cloud' => [false, false],
]);
