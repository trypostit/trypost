<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Analytics\YouTubeScopes;
use App\Support\ChannelPermissions;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery\MockInterface;

beforeEach(function (): void {
    Queue::fake();
    $this->user = connectFlowAdmin();
    connectAiTo($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
});

function connectFlowPageUrl(mixed $page): string
{
    return (string) $page->script('`${location.pathname}${location.search}`');
}

function connectFlowWaitForUrl(mixed $page, string $url): void
{
    $url = json_encode($url);

    waitForCondition($page, "`\${location.pathname}\${location.search}` === {$url}");
}

function connectFlowBackLeavesTheFlow(mixed $page, string $previousUrl): void
{
    $page->script('window.__beforeBack = true');
    $page->back();
    waitForCondition($page, 'window.__beforeBack === undefined && document.readyState === "complete"');
    connectFlowWaitForUrl($page, $previousUrl);

    $page->assertMissing('@connect-finish')->assertMissing('@connect-identities');
}

function connectFlowStubFacebook(): void
{
    fakeFacebookPagesLogin([...ChannelPermissions::requestedScopes(Platform::Facebook)]);
}

function connectFlowLinkedInLogin(): void
{
    $login = new SocialiteUser;
    $login->map(['id' => 'li-member', 'name' => 'Brand on LinkedIn', 'nickname' => null, 'avatar' => null]);
    $login->setToken('li-token')->setRefreshToken('li-refresh')->setExpiresIn(7200)->setApprovedScopes(ChannelPermissions::requestedScopes(Platform::LinkedIn));

    stubConnectProvider('linkedin-openid', 'app.social.linkedin.callback', ['code' => 'code-1'], $login);

    Http::fake([config('trypost.platforms.linkedin.api').'/*' => Http::response(['elements' => [], 'vanityName' => 'brand'])]);
}

function connectFlowPickAndFinish(mixed $page, string $identityKey): void
{
    $card = "[data-testid=\"connect-identity-{$identityKey}\"]";
    waitFor($page, $card);

    if ($page->script("document.querySelector('[data-testid=\"connect-identity-{$identityKey}\"]').dataset.selected") !== 'true') {
        $page->click($card);
    }

    waitForState($page, '@connect-finish', '!element.disabled');
    $page->click('@connect-finish');
}

function connectFlowFinishReconnect(mixed $page): void
{
    waitForState($page, '@connect-finish', '!element.disabled');
    $page->click('@connect-finish');
}

function connectFlowThroughGrid(mixed $page, string $trigger, string $ready): string
{
    waitFor($page, $ready);
    $startUrl = connectFlowPageUrl($page);
    waitFor($page, $trigger);
    $page->click($trigger);
    waitForOpen($page, '@connect-channel-dialog');
    waitFor($page, '@connect-channel-facebook');
    $page->click('@connect-channel-facebook');

    return $startUrl;
}

function connectFlowThroughButton(mixed $page, string $button): string
{
    waitForState($page, $button, inViewport());
    $startUrl = connectFlowPageUrl($page);
    $page->click($button);

    return $startUrl;
}

function connectFlowChannel(Platform $platform, array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->create(['workspace_id' => test()->workspace->id, 'platform' => $platform, ...$attributes]);
}

test('a new channel connected from any page comes back to that page and query, with its posting goal open', function (Closure $start, string $identity, ?string $landing = null): void {
    connectFlowStubFacebook();
    connectFlowLinkedInLogin();
    fakeXConnect();
    setInboxNetworksEnabled(true);

    [$url, $open] = $start();

    $page = visit($url)->resize(1440, 900);
    $startUrl = $open($page);
    connectFlowPickAndFinish($page, $identity);

    connectFlowWaitForUrl($page, $landing ?? $startUrl);
    waitFor($page, '@goal-flow');
    $page->assertMissing('@post-composer-dialog');

    [$platform, $platformUserId] = explode(':', $identity);
    $connected = $this->workspace->socialAccounts()->where('platform_user_id', $platformUserId)->sole();

    expect($connected->platform->value)->toBe($platform)
        ->and($page->script("document.querySelector('[data-testid=\"goal-flow\"]') !== null"))->toBeTrue();

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
})->with([
    'workspace menu, new channel' => [fn () => [
        route('app.posts.index', ['tab' => 'drafts']),
        function (mixed $page): string {
            waitFor($page, '@publish-page');
            $startUrl = connectFlowPageUrl($page);
            $page->click('@sidebar-new');
            waitFor($page, '@sidebar-new-channel');
            $page->click('@sidebar-new-channel');
            waitForOpen($page, '@connect-channel-dialog');
            $page->click('@connect-channel-facebook');

            return $startUrl;
        },
    ], 'facebook:page-1'],
    'sidebar connect, on the page of another channel' => [function () {
        $other = connectFlowChannel(Platform::X);

        return [
            route('app.channels.publish', ['account' => $other, 'tab' => 'drafts']),
            fn (mixed $page): string => connectFlowThroughGrid($page, '@sidebar-channels-connect', '@publish-page'),
        ];
    }, 'facebook:page-1'],
    'sidebar connect, with no channel yet' => [fn () => [
        route('app.posts.board', ['ref' => 'sidebar']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@sidebar-channels-empty', '@sidebar-channels-empty'),
    ], 'facebook:page-1'],
    'sidebar suggested network, with no channel yet' => [fn () => [
        route('app.repurposes.index', ['ref' => 'sidebar']),
        fn (mixed $page): string => connectFlowThroughButton($page, '@sidebar-channels-empty-connect-linkedin'),
    ], 'linkedin:li-member'],
    'command palette' => [fn () => [
        route('app.posts.index', ['tab' => 'sent']),
        function (mixed $page): string {
            waitFor($page, '@app-content-shell');
            $startUrl = connectFlowPageUrl($page);
            $page->keys('@app-content-shell', 'ControlOrMeta+k');
            waitFor($page, '@command-palette-input');
            $page->type('@command-palette-input', 'connect');
            waitFor($page, '@command-palette-item-action-connect-channel');
            $page->click('@command-palette-item-action-connect-channel');
            waitForOpen($page, '@connect-channel-dialog');
            waitFor($page, '@connect-channel-facebook');
            $page->click('@connect-channel-facebook');

            return $startUrl;
        },
    ], 'facebook:page-1'],
    'channel filter with no channel' => [fn () => [
        route('app.insights', ['range' => '30d']),
        function (mixed $page): string {
            waitFor($page, '@analytics-channel-filter');
            $startUrl = connectFlowPageUrl($page);
            $page->click('@analytics-channel-filter');
            waitFor($page, '@analytics-channel-connect');
            $page->click('@analytics-channel-connect');
            waitForOpen($page, '@connect-channel-dialog');
            waitFor($page, '@connect-channel-facebook');
            $page->click('@connect-channel-facebook');

            return $startUrl;
        },
    ], 'facebook:page-1'],
    'publish welcome' => [fn () => [
        route('app.posts.index', ['tab' => 'sent']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@publish-welcome-connect', '@publish-welcome-connect'),
    ], 'facebook:page-1'],
    'publish empty tab, connect more' => [function () {
        connectFlowChannel(Platform::X);

        return [
            route('app.posts.index', ['tab' => 'drafts']),
            fn (mixed $page): string => connectFlowThroughGrid($page, '@publish-empty-connect-more', '@publish-empty-connect-more'),
        ];
    }, 'facebook:page-1'],
    'board welcome' => [fn () => [
        route('app.posts.board', ['ref' => 'board']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@publish-welcome-connect', '@publish-board'),
    ], 'facebook:page-1'],
    'repurposes empty state' => [fn () => [
        route('app.repurposes.index', ['ref' => 'empty']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@repurposes-empty-connect', '@repurposes-empty'),
    ], 'facebook:page-1'],
    'insights empty state' => [fn () => [
        route('app.insights', ['range' => '30d']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@analytics-empty-connect', '@analytics-empty-state'),
    ], 'facebook:page-1'],
    'inbox empty state' => [fn () => [
        route('app.inbox.index', ['tab' => 'comments', 'sort' => 'oldest']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@inbox-empty-connect', '@inbox-empty'),
    ], 'facebook:page-1'],
    'inbox mentions network' => [function () {
        connectFlowChannel(Platform::YouTube, ['scopes' => YouTubeScopes::COMMENTS]);

        return [
            route('app.inbox.list.index', ['tab' => 'mentions']),
            fn (mixed $page): string => connectFlowThroughButton($page, '@inbox-mentions-connect-x'),
        ];
    }, 'x:x-brand'],
    'channels page header' => [function () {
        connectFlowChannel(Platform::X);

        return [
            route('app.workspace.channels', ['ref' => 'header']),
            fn (mixed $page): string => connectFlowThroughGrid($page, '@channels-connect', '@channels-list'),
        ];
    }, 'facebook:page-1'],
    'channels page empty state' => [fn () => [
        route('app.workspace.channels', ['ref' => 'empty']),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@channels-empty-connect', '@channels-empty'),
    ], 'facebook:page-1'],
    'composer, connect to post' => [fn () => [
        route('app.posts.create'),
        fn (mixed $page): string => connectFlowThroughGrid($page, '@composer-connect-channel', '@post-composer-dialog'),
    ], 'facebook:page-1'],
]);

test('a new channel connected from the channel picker of an open edit comes back to the list without the composer', function (): void {
    connectFlowStubFacebook();
    $draft = Post::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'content' => 'No channel yet']);

    $page = visit(route('app.posts.index', ['tab' => 'drafts', 'edit' => $draft->id]))->resize(1440, 900);
    waitForOpen($page, '@post-composer-dialog');
    $startUrl = connectFlowPageUrl($page);
    waitFor($page, '@composer-add-account');
    $page->click('@composer-add-account');
    waitFor($page, '@composer-accounts-connect');
    $page->click('@composer-accounts-connect');
    waitForOpen($page, '@connect-channel-dialog');
    waitFor($page, '@connect-channel-facebook');
    $page->click('@connect-channel-facebook');
    connectFlowPickAndFinish($page, 'facebook:page-1');

    connectFlowWaitForUrl($page, route('app.posts.index', ['tab' => 'drafts'], absolute: false));
    waitFor($page, '@goal-flow');
    letPageRun($page, 300);
    $page->assertMissing('@post-composer-dialog');

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

function connectFlowFacebookPage(Status $status = Status::TokenExpired, array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->facebook()->withInboxCommentScopes()->create([
        'workspace_id' => test()->workspace->id,
        'platform_user_id' => 'page-1',
        'display_name' => 'Bakery Downtown',
        'status' => $status,
        ...$attributes,
    ]);
}

function connectFlowInboxConversation(SocialAccount $channel): InboxConversation
{
    $conversation = InboxConversation::factory()->create(['social_account_id' => $channel->id, 'subject_text' => 'My launch post']);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['body' => 'Love it']);
    RecountInboxConversation::execute($conversation);

    return $conversation;
}

test('a channel reconnected from any page comes back to that page and query, without the posting goal', function (Closure $start): void {
    connectFlowStubFacebook();
    setInboxNetworksEnabled(true);

    [$channel, $url, $open, $after] = [...$start(), null];

    $page = visit($url)->resize(1440, 900);
    $startUrl = $open($page, $channel);
    waitForState($page, '[data-testid="connect-identity-facebook:page-1"]', "element.dataset.selected === 'true'");
    connectFlowFinishReconnect($page);

    connectFlowWaitForUrl($page, $startUrl);
    waitForCondition($page, 'document.readyState === "complete"');
    letPageRun($page, 300);
    $page->assertMissing('@goal-flow')->assertMissing('@connect-channel-dialog');

    expect($channel->fresh()->status)->toBe(Status::Connected)
        ->and($this->workspace->socialAccounts()->where('platform', Platform::Facebook)->count())->toBe(1);

    if ($after !== null) {
        $after($page, $channel);
    }

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
})->with([
    'channels page, reconnect' => [function () {
        $channel = connectFlowFacebookPage();

        return [$channel, route('app.workspace.channels', ['ref' => 'list']), fn (mixed $page, SocialAccount $channel): string => connectFlowThroughButton($page, "@channel-reconnect-{$channel->id}")];
    }],
    'channels page menu, refresh a connected channel' => [function () {
        $channel = connectFlowFacebookPage(Status::Connected);

        return [$channel, route('app.workspace.channels', ['ref' => 'menu']), function (mixed $page, SocialAccount $channel): string {
            waitFor($page, "@channel-menu-{$channel->id}");
            $startUrl = connectFlowPageUrl($page);
            $page->click("@channel-menu-{$channel->id}");
            waitFor($page, "@channel-menu-reconnect-{$channel->id}");
            $page->click("@channel-menu-reconnect-{$channel->id}");

            return $startUrl;
        }];
    }],
    'sidebar lost connection dot' => [function () {
        $channel = connectFlowFacebookPage();

        return [$channel, route('app.posts.index', ['tab' => 'drafts']), fn (mixed $page, SocialAccount $channel): string => connectFlowThroughButton($page, "@sidebar-channel-{$channel->id}-lost")];
    }],
    'channel insights permission notice' => [function () {
        $channel = connectFlowFacebookPage(Status::Connected, ['scopes' => ['pages_show_list', 'pages_manage_posts']]);

        return [
            $channel,
            route('app.channels.insights', ['account' => $channel, 'range' => '30d']),
            fn (mixed $page, SocialAccount $channel): string => connectFlowThroughButton($page, '@channel-permission-notice-reconnect'),
            fn (mixed $page): mixed => waitForGone($page, '@channel-permission-notice'),
        ];
    }],
    'inbox notice, one channel' => [function () {
        $channel = connectFlowFacebookPage();
        connectFlowInboxConversation(connectFlowChannel(Platform::Bluesky, ['scopes' => ['atproto']]));

        return [
            $channel,
            route('app.inbox.index', ['tab' => 'comments', 'status' => 'resolved', 'sort' => 'oldest']),
            fn (mixed $page, SocialAccount $channel): string => connectFlowThroughButton($page, "@inbox-reconnect-button-{$channel->id}"),
            fn (mixed $page, SocialAccount $channel): mixed => waitForGone($page, "@inbox-reconnect-button-{$channel->id}"),
        ];
    }],
    'inbox notices list, several channels' => [function () {
        $channel = connectFlowFacebookPage();
        SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['workspace_id' => test()->workspace->id, 'status' => Status::TokenExpired]);

        return [$channel, route('app.inbox.index', ['tab' => 'comments', 'sort' => 'oldest']), function (mixed $page, SocialAccount $channel): string {
            waitForState($page, '@inbox-notices-link', inViewport());
            $startUrl = connectFlowPageUrl($page);
            $page->click('@inbox-notices-link');
            waitForOpen($page, '@inbox-notices-popover');
            waitForState($page, "@inbox-reconnect-button-{$channel->id}", inViewport());
            $page->click("@inbox-reconnect-button-{$channel->id}");

            return $startUrl;
        }];
    }],
    'inbox notices list, sync error' => [function () {
        $channel = connectFlowFacebookPage(Status::Connected);
        InboxSyncState::factory()->create(['social_account_id' => $channel->id, 'kind' => ConversationKind::Comment, 'sync_error' => SyncError::PermissionMissing]);
        SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['workspace_id' => test()->workspace->id, 'status' => Status::TokenExpired]);

        return [$channel, route('app.inbox.index', ['tab' => 'comments', 'sort' => 'oldest']), function (mixed $page, SocialAccount $channel): string {
            waitForState($page, '@inbox-notices-link', inViewport());
            $startUrl = connectFlowPageUrl($page);
            $page->click('@inbox-notices-link');
            waitForOpen($page, '@inbox-notices-popover');
            waitForState($page, "@inbox-sync-error-reconnect-{$channel->id}", inViewport());
            $page->click("@inbox-sync-error-reconnect-{$channel->id}");

            return $startUrl;
        }];
    }],
    'inbox reply box of a conversation' => [function () {
        $channel = connectFlowFacebookPage();
        $conversation = connectFlowInboxConversation($channel);

        return [
            $channel,
            route('app.inbox.conversations.show', ['conversation' => $conversation, 'status' => 'all', 'sort' => 'oldest']),
            fn (mixed $page): string => connectFlowThroughButton($page, '@inbox-reply-reconnect-button'),
            fn (mixed $page): mixed => waitFor($page, '@inbox-reply-input'),
        ];
    }],
]);

function connectFlowHeldBackX(): SocialAccount
{
    fakeXConnect();

    return connectFlowChannel(Platform::X, ['platform_user_id' => 'x-brand', 'username' => 'brand', 'scopes' => ['tweet.read', 'users.read']]);
}

test('save and reconnect on an edit comes back to the composer on the saved draft, without the posting goal', function (): void {
    $channel = connectFlowHeldBackX();
    $post = Post::factory()->forAccount($channel, ContentType::XPost)->create([
        'user_id' => $this->user->id,
        'content' => 'Held back',
    ]);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']))->resize(1440, 900);
    waitFor($page, "@post-edit-{$post->id}");
    $listUrl = connectFlowPageUrl($page);
    $page->click("@post-edit-{$post->id}");
    waitFor($page, "@channel-permission-warning-{$channel->id}-reconnect");
    $editUrl = connectFlowPageUrl($page);
    $page->fill("@composer-caption-{$channel->id}", 'Edited before reconnecting');
    $page->click("@channel-permission-warning-{$channel->id}-reconnect");
    connectFlowFinishReconnect($page);

    connectFlowWaitForUrl($page, $editUrl);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$channel->id}");
    letPageRun($page, 300);
    $page->assertValue("@composer-caption-{$channel->id}", 'Edited before reconnecting')
        ->assertMissing("@channel-permission-warning-{$channel->id}")
        ->assertMissing('@goal-flow');

    expect($channel->fresh()->scopes)->toContain('tweet.write')
        ->and($post->fresh()->content)->toContain('Edited before reconnecting');

    connectFlowBackLeavesTheFlow($page, $listUrl);
    $page->assertNoJavaScriptErrors();
});

test('save and reconnect on a new post for several channels comes back to the draft of the reconnected channel', function (): void {
    $channel = connectFlowHeldBackX();
    $bluesky = connectFlowChannel(Platform::Bluesky);

    $page = visit(route('app.posts.create'))->resize(1440, 900);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    $page->fill('@composer-base-content', 'New post to reconnect')
        ->click('@composer-add-account')
        ->click("@composer-account-option-{$bluesky->id}")
        ->click("@composer-account-option-{$channel->id}")
        ->click('@composer-next');
    waitFor($page, "@channel-permission-warning-{$channel->id}-reconnect");
    $page->click("@channel-permission-warning-{$channel->id}-reconnect");
    connectFlowFinishReconnect($page);

    $xDraft = Post::query()->where('social_account_id', $channel->id)->sole();
    waitForOpen($page, '@post-composer-dialog');
    waitForCondition($page, "new URLSearchParams(location.search).get('edit') === '{$xDraft->id}'");
    waitFor($page, "@composer-caption-{$channel->id}");
    letPageRun($page, 300);
    $page->assertValue("@composer-caption-{$channel->id}", 'New post to reconnect')
        ->assertMissing("@composer-caption-{$bluesky->id}")
        ->assertMissing('@goal-flow');

    expect(Post::query()->where('social_account_id', $bluesky->id)->sole()->status)->toBe(PostStatus::Draft);

    connectFlowBackLeavesTheFlow($page, route('app.posts.index', ['tab' => 'drafts'], absolute: false));
    $page->assertNoJavaScriptErrors();
});

function connectFlowInstagramThroughFacebook(): SocialAccount
{
    $login = new SocialiteUser;
    $login->map(['id' => 'fb-user', 'name' => 'Owner']);
    $login->setToken('fb-user-token');
    stubConnectProvider('facebook', 'app.social.instagram-facebook.callback', ['code' => 'code-1'], $login);

    $graphApi = config('trypost.platforms.instagram-facebook.graph_api');
    Http::fake([
        "{$graphApi}/me/permissions*" => Http::response(['data' => Arr::map(ChannelPermissions::requestedScopes(Platform::InstagramFacebook), fn (string $permission): array => ['permission' => $permission, 'status' => 'granted'])]),
        "{$graphApi}/me/businesses*" => Http::response(['data' => []]),
        "{$graphApi}/me/accounts*" => Http::response(['data' => [
            ['id' => 'page-1', 'name' => 'Bakery Downtown', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-1', 'instagram_business_account' => ['id' => 'ig-1']],
        ]]),
        "{$graphApi}/ig-1*" => Http::response(['username' => 'bakery', 'name' => 'Bakery', 'profile_picture_url' => null]),
        "{$graphApi}/*" => Http::response(['id' => 'fb-user', 'name' => 'Owner']),
        '*' => Http::response([]),
    ]);

    return SocialAccount::factory()->instagram()->create([
        'workspace_id' => test()->workspace->id,
        'platform_user_id' => 'ig-login-1',
        'username' => 'bakery',
        'meta' => ['ig_user_id' => 'ig-1'],
    ]);
}

function connectFlowFinishThroughFacebookRequirements(mixed $page, SocialAccount $channel): string
{
    waitFor($page, '@instagram-facebook-requirements-connect');
    $startUrl = connectFlowPageUrl($page);
    $page->click('@instagram-facebook-requirements-connect');
    waitForState($page, '[data-testid="connect-identity-instagram-facebook:ig-1"]', "element.dataset.selected === 'true'");
    connectFlowFinishReconnect($page);

    return $startUrl;
}

test('linking facebook to an instagram channel from the channels page comes back to that page and query', function (): void {
    $channel = connectFlowInstagramThroughFacebook();

    $page = visit(route('app.workspace.channels', ['ref' => 'link']))->resize(1440, 900);
    waitFor($page, "@channel-menu-{$channel->id}");
    $page->click("@channel-menu-{$channel->id}");
    waitFor($page, "@channel-menu-link-facebook-{$channel->id}");
    $page->click("@channel-menu-link-facebook-{$channel->id}");
    $startUrl = connectFlowFinishThroughFacebookRequirements($page, $channel);

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, "@channel-list-row-{$channel->id}");
    letPageRun($page, 300);
    $page->assertMissing('@goal-flow');

    expect($channel->fresh()->platform)->toBe(Platform::InstagramFacebook)
        ->and($this->workspace->socialAccounts()->count())->toBe(1);

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('saving a reel to add music through facebook comes back to the page under the composer', function (): void {
    $channel = connectFlowInstagramThroughFacebook();
    $post = Post::factory()->forAccount($channel, ContentType::InstagramReel)->create([
        'user_id' => $this->user->id,
        'content' => 'Reel with music',
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->addDay()->startOfHour(),
        'media' => [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']],
    ]);

    $page = visit(route('app.posts.index', ['tab' => 'queue']))->resize(1440, 900);
    waitFor($page, "@post-edit-{$post->id}");
    $page->click("@post-edit-{$post->id}");
    waitFor($page, '@instagram-music-add');
    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitForGone($page, '@post-composer-dialog');
    $startUrl = connectFlowFinishThroughFacebookRequirements($page, $channel);

    connectFlowWaitForUrl($page, $startUrl);
    letPageRun($page, 300);
    $page->assertMissing('@goal-flow')->assertMissing('@post-composer-dialog');

    expect($channel->fresh()->platform)->toBe(Platform::InstagramFacebook)
        ->and($post->fresh()->status)->toBe(PostStatus::Scheduled);

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

/**
 * @param  array<string, string>  ...$callbackQueries
 */
function connectFlowFacebookConsents(array ...$callbackQueries): void
{
    $login = new SocialiteUser;
    $login->map(['id' => 'fb-user', 'name' => 'Owner']);
    $login->setToken('fb-user-token');

    $stub = Mockery::mock();
    $stub->shouldReceive('redirect')->andReturn(...Arr::map($callbackQueries, fn (array $query): MockInterface => Mockery::mock([
        'getTargetUrl' => route('app.social.facebook.callback', $query),
    ])));
    $stub->shouldReceive('user')->andReturn($login);
    $stub->shouldIgnoreMissing($stub);

    Socialite::shouldReceive('driver')->with('facebook')->andReturn($stub);
}

function connectFlowStartFromDrafts(mixed $page, string $network = 'facebook'): string
{
    waitFor($page, '@publish-empty-connect-more');
    $startUrl = connectFlowPageUrl($page);
    $page->click('@publish-empty-connect-more');
    waitForOpen($page, '@connect-channel-dialog');
    waitFor($page, "@connect-channel-{$network}");
    $page->click("@connect-channel-{$network}");

    return $startUrl;
}

function connectFlowDraftsPage(): mixed
{
    connectFlowChannel(Platform::X);

    return visit(route('app.posts.index', ['tab' => 'drafts', 'labels' => 'none']))->resize(1440, 900);
}

function connectFlowExpectsLinkBackTo(mixed $page, string $link, string $startUrl): void
{
    expect($page->script("new URL(document.querySelector('[data-testid=\"{$link}\"]').href).searchParams.get('return_to')"))->toBe($startUrl);
}

test('a consent cancelled on the network goes back to the page and query it started from', function (): void {
    connectFlowFacebookConsents(['error' => 'access_denied', 'error_reason' => 'user_denied']);
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-state-cancelled');
    connectFlowExpectsLinkBackTo($page, 'connect-retry', $startUrl);

    $page->click('@connect-back');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertMissing('@goal-flow')->assertNoJavaScriptErrors();
    expect($this->workspace->socialAccounts()->where('platform', Platform::Facebook)->exists())->toBeFalse();
});

test('try again after a cancelled consent finishes back on the page and query it started from', function (): void {
    connectFlowFacebookConsents(['error' => 'access_denied'], ['code' => 'code-2']);
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-state-cancelled');
    $page->click('@connect-retry');
    connectFlowPickAndFinish($page, 'facebook:page-1');

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, '@goal-flow');
    $page->assertNoJavaScriptErrors();
});

test('a login without the publish permission is refused, and back and connect again keep the page and query', function (): void {
    $graphApi = config('trypost.platforms.facebook.graph_api');
    Http::fake(["{$graphApi}/me/permissions*" => Http::response(['data' => [
        ['permission' => 'pages_show_list', 'status' => 'granted'],
        ['permission' => 'pages_manage_posts', 'status' => 'declined'],
    ]])]);
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-state-missing_permission');
    connectFlowExpectsLinkBackTo($page, 'connect-retry', $startUrl);

    $page->click('@connect-back');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertNoJavaScriptErrors();
    expect($this->workspace->socialAccounts()->where('platform', Platform::Facebook)->exists())->toBeFalse();
});

test('an offer left open too long expires, and back and start again keep the page and query', function (): void {
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-identities');

    $this->travel(PendingConnection::TTL_MINUTES + 1)->minutes();
    $page->navigate(route('app.social.connect.show', Platform::Facebook));
    waitFor($page, '@connect-state-expired');
    connectFlowExpectsLinkBackTo($page, 'connect-retry', $startUrl);

    $page->click('@connect-back');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('switching account restarts the login and finishes back on the page and query it started from', function (): void {
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-identities');
    $page->click('@connect-switch-account');
    waitFor($page, '@connect-switch-connect');
    expect($page->script("new URL(document.querySelector('[data-testid=\"connect-switch-connect\"]').href).searchParams.get('switch')"))->toBe('1');
    connectFlowExpectsLinkBackTo($page, 'connect-switch-connect', $startUrl);
    $page->click('@connect-switch-connect');
    connectFlowPickAndFinish($page, 'facebook:page-1');

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, '@goal-flow');
    $page->assertNoJavaScriptErrors();
});

test('closing the confirmation page goes back to the page and query it started from, connecting nothing', function (): void {
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-identities');
    $page->click('@connect-close');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertMissing('@goal-flow')->assertNoJavaScriptErrors();
    expect($this->workspace->socialAccounts()->where('platform', Platform::Facebook)->exists())->toBeFalse();
});

test('browser back on the confirmation page returns to the page and query it started from', function (): void {
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-identities');
    $page->back();

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, '@publish-page');
    $page->assertMissing('@connect-identities')->assertNoJavaScriptErrors();
});

test('when every page is already connected, closing goes back to the page and query it started from', function (): void {
    connectFlowStubFacebook();
    foreach (['page-1', 'page-2', 'page-3'] as $pageId) {
        SocialAccount::factory()->facebook()->create(['workspace_id' => $this->workspace->id, 'platform_user_id' => $pageId]);
    }

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-all-connected');
    $page->click('@connect-close');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('several pages picked finish back on the page and query, with the goal of the first new channel', function (): void {
    connectFlowStubFacebook();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page);
    waitFor($page, '@connect-identities');
    $page->click('[data-testid="connect-identity-facebook:page-1"]')
        ->click('[data-testid="connect-identity-facebook:page-3"]');
    waitForState($page, '@connect-finish', '!element.disabled');
    $page->click('@connect-finish');

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, '@goal-flow');

    expect($this->workspace->socialAccounts()->where('platform', Platform::Facebook)->pluck('platform_user_id')->sort()->values()->all())->toBe(['page-1', 'page-3']);

    connectFlowBackLeavesTheFlow($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('a bluesky connection through its form finishes back on the page and query it started from', function (): void {
    fakeBlueskyLogin();

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page, 'bluesky');
    finishBlueskyConnect($page);

    connectFlowWaitForUrl($page, $startUrl);
    waitFor($page, '@goal-flow');

    $page->back();
    waitForPath($page, route('app.social.bluesky.connect', absolute: false));
    $page->assertMissing('@connect-finish')->assertNoJavaScriptErrors();
});

test('closing the mastodon form goes back to the page and query it started from', function (): void {
    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page, 'mastodon');
    waitFor($page, '@mastodon-instance');
    $page->click('@connect-close');

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('telegram connects in place, never leaving the page or its query', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'result' => ['username' => 'TryPostBot']])]);

    $page = connectFlowDraftsPage();
    $startUrl = connectFlowStartFromDrafts($page, 'telegram');
    waitFor($page, '@telegram-connect-steps');
    letPageRun($page, 300);

    connectFlowWaitForUrl($page, $startUrl);
    $page->assertNoJavaScriptErrors();
});

test('a connection started on the page of a channel deleted meanwhile finishes on the new channel', function (): void {
    connectFlowStubFacebook();
    $gone = connectFlowChannel(Platform::X);

    $page = visit(route('app.channels.insights', ['account' => $gone, 'range' => '30d']))->resize(1440, 900);
    connectFlowThroughGrid($page, '@sidebar-channels-connect', '@sidebar-channels-connect');
    waitFor($page, '@connect-identities');
    $gone->delete();
    connectFlowPickAndFinish($page, 'facebook:page-1');

    $connected = $this->workspace->socialAccounts()->where('platform_user_id', 'page-1')->sole();
    connectFlowWaitForUrl($page, route('app.channels.publish', $connected, absolute: false));
    waitFor($page, '@goal-flow');
    $page->assertNoJavaScriptErrors();
});
