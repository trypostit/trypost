<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Actions\Admin\User\Profile\BuildActivity;
use App\Actions\Admin\User\Profile\BuildPosts;
use App\Actions\Admin\User\Profile\BuildWorkspaces;
use App\Enums\Admin\ActionType;
use App\Enums\Billing\Interval;
use App\Enums\Changelog\Reaction;
use App\Enums\Plan\Slug;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Enums\User\Locale;
use App\Enums\User\PreviousSoftware;
use App\Models\AccessToken;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\ChangelogEntry;
use App\Models\ChangelogEntryView;
use App\Models\Invite;
use App\Models\MediaSourceConnection;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

beforeEach(function (): void {
    $this->admin = admin(['name' => 'Admin']);
    $this->user = workspaceOwner(['name' => 'Grace', 'utm_source' => 'google', 'google_id' => 'g-1'], ['name' => 'Grace Co']);
    $this->workspace = $this->user->currentWorkspace;
});

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

test('the overview shows how the user signs in, came in and was last seen', function (): void {
    $this->freezeSecond();
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $this->user->id, 'ip_address' => '203.0.113.7', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $this->user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('user.name', 'Grace')
            ->where('overview.sign_in.methods', ['google', 'email'])
            ->where('overview.attribution.utm_source', 'google')
            ->where('overview.last_seen.ip', '203.0.113.7')
            ->where('overview.last_seen.at', now()->startOfSecond()->toIso8601String()),
        );
});

test('the overview links to the Stripe dashboard without a dashboard configuration', function (): void {
    config([
        'cashier.secret' => 'rk_test_fake',
        'services.stripe' => [],
    ]);
    $this->user->account->forceFill(['stripe_id' => 'cus_grace'])->saveQuietly();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $this->user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.links.stripe_id', 'cus_grace'),
        );
});

test('the overview of a user who only signs in with GitHub and has no account shows no password', function (): void {
    $user = User::factory()->create(['password' => null, 'github_id' => 'gh-1']);
    $user->forceFill(['account_id' => null])->saveQuietly();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $user))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.sign_in.methods', ['github']),
        );
});

test('the overview names the tool the user used before and keeps their language and zone with their preferences', function (): void {
    $this->user->update(['previous_software' => PreviousSoftware::SproutSocial, 'locale' => Locale::PortugueseBrazil, 'timezone' => 'America/Sao_Paulo']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $this->user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.welcome.previous_software', 'Sprout Social')
            ->where('overview.preferences.locale', Locale::PortugueseBrazil->value)
            ->where('overview.preferences.timezone', 'America/Sao_Paulo')
            ->missing('overview.signup.locale')
            ->missing('overview.signup.timezone'),
        );
});

test('the posts tab leaves imported posts out and lists the latest failures first, undated ones last, up to the limit', function (): void {
    $channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    Post::factory()->forAccount($channel)->published()->imported()->count(3)->create(['user_id' => $this->user->id]);
    $undated = Post::factory()->forAccount($channel)->failed()->create(['user_id' => $this->user->id, 'publication_updated_at' => null]);
    $failures = collect(range(1, BuildPosts::RECENT_FAILURES))->map(fn (int $daysAgo): Post => Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $this->user->id,
        'publication_updated_at' => now()->subDays($daysAgo),
    ]));

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'posts']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'posts',
            fn (AssertableInertia $reload) => $reload
                ->where('posts.total', BuildPosts::RECENT_FAILURES + 1)
                ->where('posts.by_status.published', 0)
                ->has('posts.recent_failures', BuildPosts::RECENT_FAILURES)
                ->where('posts.recent_failures.0.id', $failures->first()->id)
                ->where('posts.recent_failures', fn ($recent): bool => collect($recent)->pluck('id')->doesntContain($undated->id)),
        ));
});

test('the workspaces tab lists channels, members and pending invites', function (): void {
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedInPage, 'status' => Status::TokenExpired]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    Invite::factory()->create(['account_id' => $this->user->account_id, 'email' => 'new@example.test']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.name', 'Grace Co')
                ->where('workspaces.workspaces.0.is_owner', true)
                ->has('workspaces.workspaces.0.channels', 2)
                ->where('workspaces.workspaces.0.channels_by_network', ['linkedin' => 1, 'x' => 1])
                ->has('workspaces.workspaces.0.members', 1)
                ->where('workspaces.channels_by_network', ['linkedin' => 1, 'x' => 1])
                ->where('workspaces.pending_invites.0.email', 'new@example.test'),
        ));
});

test('the workspaces tab links each channel to its profile on the network', function (): void {
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X, 'username' => 'gracehopper', 'position' => 1]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X, 'username' => null, 'position' => 2]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.channels.0.profile_url', 'https://x.com/gracehopper')
                ->where('workspaces.workspaces.0.channels.1.profile_url', null),
        ));
});

test('the workspaces tab shows the latest follower count of each channel', function (): void {
    $measured = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X, 'position' => 1]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X, 'position' => 2]);
    $identity = ['workspace_id' => $this->workspace->id, 'social_account_id' => $measured->id, 'social_account_key' => $measured->id, 'network' => 'x', 'platform' => Platform::X, 'platform_user_id' => $measured->platform_user_id];
    AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'date' => today()->subDays(2), 'followers_count' => 900]);
    AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'date' => today()->subDay(), 'followers_count' => 1200]);
    AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'date' => today(), 'followers_count' => null]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.channels.0.followers', 1200)
                ->where('workspaces.workspaces.0.channels.1.followers', null),
        ));
});

test('the workspaces tab keeps the follower count a channel had before it was connected again', function (): void {
    $reconnected = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $this->workspace->id,
        'social_account_id' => null,
        'social_account_key' => Str::uuid()->toString(),
        'network' => 'x',
        'platform' => Platform::X,
        'platform_user_id' => $reconnected->platform_user_id,
        'date' => today()->subDay(),
        'followers_count' => 4200,
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload->where('workspaces.workspaces.0.channels.0.followers', 4200),
        ));
});

test('loading workspaces reads followers with the same number of queries however many channels there are', function (): void {
    $queries = function (): int {
        $user = $this->user->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            BuildWorkspaces::execute($user);

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);

    $withOneChannel = $queries();

    $other = Workspace::factory()->create(['account_id' => $this->user->account_id]);
    $other->members()->attach($this->user->id, membershipPivot('admin'));
    SocialAccount::factory()->count(2)->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    SocialAccount::factory()->count(2)->create(['workspace_id' => $other->id, 'platform' => Platform::TikTok]);

    expect($queries())->toBe($withOneChannel);
});

test('the workspaces tab shows each workspace the follower count of its own channel of a shared account', function (): void {
    $other = Workspace::factory()->create(['account_id' => $this->user->account_id, 'name' => 'Grace Labs']);
    $other->members()->attach($this->user->id, membershipPivot('admin'));
    collect([[$this->workspace, 1500], [$other, 1600]])->each(function (array $workspaceAndFollowers): void {
        [$workspace, $followers] = $workspaceAndFollowers;
        $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::X, 'platform_user_id' => 'shared-x-id']);
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $channel->id,
            'social_account_key' => $channel->id,
            'network' => 'x',
            'platform' => Platform::X,
            'platform_user_id' => 'shared-x-id',
            'date' => today()->subDay(),
            'followers_count' => $followers,
        ]);
    });

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.name', 'Grace Co')
                ->where('workspaces.workspaces.0.channels.0.followers', 1500)
                ->where('workspaces.workspaces.1.name', 'Grace Labs')
                ->where('workspaces.workspaces.1.channels.0.followers', 1600),
        ));
});

test('the workspaces tab counts the channels of each workspace by network', function (): void {
    $other = Workspace::factory()->create(['account_id' => $this->user->account_id, 'name' => 'Grace Labs']);
    $other->members()->attach($this->user->id, membershipPivot('admin'));
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::InstagramFacebook]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    SocialAccount::factory()->create(['workspace_id' => $other->id, 'platform' => Platform::TikTok]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.name', 'Grace Co')
                ->where('workspaces.workspaces.0.channels_by_network', ['instagram' => 2, 'x' => 1])
                ->where('workspaces.workspaces.1.name', 'Grace Labs')
                ->where('workspaces.workspaces.1.channels_by_network', ['tiktok' => 1])
                ->where('workspaces.channels_by_network', ['instagram' => 2, 'x' => 1, 'tiktok' => 1]),
        ));
});

test('loading workspaces by itself does not query account ownership for each workspace', function (): void {
    $accountsTable = DB::connection()->getQueryGrammar()->wrapTable('accounts');
    $accountReads = function () use ($accountsTable): int {
        $user = $this->user->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            BuildWorkspaces::execute($user);

            return collect(DB::getQueryLog())
                ->filter(fn (array $query): bool => Str::contains(data_get($query, 'query'), "from {$accountsTable}"))
                ->count();
        } finally {
            DB::disableQueryLog();
        }
    };

    $withOneWorkspace = $accountReads();

    $workspaces = Workspace::factory()->count(3)->for($this->user, 'owner')
        ->create(['account_id' => $this->user->account_id]);
    $this->user->workspaces()->attach($workspaces->modelKeys(), membershipPivot('admin'));

    expect($accountReads())->toBe($withOneWorkspace);
});

test('the posts tab counts posts by network and status and the workspace content', function (): void {
    $channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    Post::factory()->forAccount($channel)->published()->count(2)->create(['user_id' => $this->user->id]);
    Post::factory()->forAccount($channel)->failed()->count(2)->create(['user_id' => $this->user->id]);
    WorkspaceLabel::factory()->count(3)->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'posts']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'posts',
            fn (AssertableInertia $reload) => $reload
                ->where('posts.total', 4)
                ->where('posts.by_status.published', 2)
                ->where('posts.by_status.failed', 2)
                ->where('posts.by_network.0.platform', 'x')
                ->has('posts.recent_failures', 2)
                ->where('posts.content.labels', 3),
        ));
});

test('the posts tab groups variants of the same network together', function (): void {
    foreach ([Platform::Instagram, Platform::InstagramFacebook, Platform::LinkedIn, Platform::LinkedInPage] as $platform) {
        $channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => $platform]);
        channelPostAt($channel, now()->subHour(), attributes: ['user_id' => $this->user->id]);
    }

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'posts']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'posts',
            fn (AssertableInertia $reload) => $reload
                ->has('posts.by_network', 2)
                ->where('posts.by_network', fn ($networks): bool => collect($networks)
                    ->pluck('published', 'platform')
                    ->sortKeys()
                    ->all() === ['instagram' => 2, 'linkedin' => 2])
                ->where('posts.by_status.published', 4),
        ));
});

test('the integrations tab lists api keys, AI apps, webhooks by host and media sources', function (): void {
    $this->travel(-1)->days();
    $revoked = AccessToken::query()->findOrFail($this->user->createToken('Old')->token->id);
    $revoked->revoke();
    $this->travelBack();
    $active = AccessToken::query()->findOrFail($this->user->createToken('New')->token->id);
    $claude = mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);
    mcpAccessToken($this->user, mcpOauthClient('ChatGPT'), $this->workspace)->revoke();
    mcpAccessToken($this->user, mcpOauthClient('Cursor'), $this->workspace)->forceFill(['expires_at' => now()->subDay()])->save();
    Webhook::factory()->create(['workspace_id' => $this->workspace->id, 'endpoint' => 'https://hooks.example.test/services/secret-path']);
    MediaSourceConnection::factory()->create(['user_id' => $this->user->id]);

    $otherUser = workspaceOwner();
    Webhook::factory()->create(['workspace_id' => $otherUser->current_workspace_id]);
    MediaSourceConnection::factory()->create(['user_id' => $otherUser->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'integrations']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'integrations',
            fn (AssertableInertia $reload) => $reload
                ->has('integrations.api_keys', 2)
                ->where('integrations.api_keys.0.id', $active->id)
                ->where('integrations.api_keys.0.revoked', false)
                ->where('integrations.api_keys.1.id', $revoked->id)
                ->where('integrations.api_keys.1.revoked', true)
                ->has('integrations.mcp_apps', 1)
                ->where('integrations.mcp_apps.0.id', "{$this->workspace->id}:{$claude->client_id}")
                ->where('integrations.mcp_apps.0.client', 'Claude')
                ->has('integrations.webhooks', 1)
                ->where('integrations.webhooks.0.host', 'hooks.example.test')
                ->missing('integrations.webhooks.0.endpoint')
                ->has('integrations.media_sources', 1)
                ->where('integrations.media_sources.0.source', 'canva'),
        ));
});

test('the integrations tab shows an MCP app with a renewable access token once per workspace', function (): void {
    $this->freezeSecond();
    $clientId = mcpOauthClient('Claude');
    $recoverable = mcpAccessToken($this->user, $clientId, $this->workspace);
    $recoverable->forceFill(['expires_at' => now()->subMinute()])->saveQuietly();
    DB::table('oauth_refresh_tokens')->insert([
        'id' => Str::random(80),
        'access_token_id' => $recoverable->id,
        'revoked' => false,
        'expires_at' => now()->addMonth(),
    ]);

    $otherWorkspace = Workspace::factory()->for($this->user, 'owner')
        ->create(['account_id' => $this->user->account_id, 'name' => 'Second workspace']);
    $this->user->workspaces()->attach($otherWorkspace, membershipPivot('admin'));

    mcpAccessToken($this->user, $clientId, $otherWorkspace)->forceFill([
        'last_used_at' => now(),
    ])->saveQuietly();
    $this->travel(1)->minute();
    mcpAccessToken($this->user, $clientId, $otherWorkspace);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'integrations']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'integrations',
            fn (AssertableInertia $reload) => $reload
                ->has('integrations.mcp_apps', 2)
                ->where('integrations.mcp_apps.0.workspace_name', 'Second workspace')
                ->where('integrations.mcp_apps.0.last_used_at', now()->subMinute()->toIso8601String())
                ->where('integrations.mcp_apps.1.id', "{$this->workspace->id}:{$clientId}"),
        ));
});

test('the billing tab shows the stored subscription and reads cards and discount from Stripe', function (): void {
    subscribeAccount($this->user->account, ['type' => 'legacy', 'stripe_id' => 'sub_old', 'stripe_status' => 'canceled', 'stripe_price' => 'price_old', 'ends_at' => now()->subMonth()]);
    fakeStripeBilling($this->user->account, coupon: ['name' => 'Black Friday', 'percent_off' => 50, 'duration' => 'once'], cardBrand: 'visa', paidInvoices: 2);
    $this->user->account->subscription()->update(['ends_at' => now()->addWeek()]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->whereNot('billing.subscription.cancels_at', null)
                ->where('billing.subscription.state', 'cancelling')
                ->where('billing.stripe.error', null)
                ->where('billing.stripe.discount.name', 'Black Friday')
                ->where('billing.stripe.discount.value', '50%')
                ->where('billing.stripe.cards.0.brand', 'visa')
                ->has('billing.stripe.used_discounts', 1)
                ->where('billing.stripe.used_discounts.0.name', 'Black Friday')
                ->where('billing.stripe.used_discounts.0.amount_off', '$18.00')
                ->where('billing.account.stripe_id', $this->user->account->stripe_id),
        ));
});

test('the billing tab shows the channels the plan covers and whether they need review', function (): void {
    $this->user->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($this->user->account, ['quantity' => 1]);
    SocialAccount::factory()->count(31)->create(['workspace_id' => $this->workspace->id]);
    fakeStripeReads(down: true);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload->where('billing.channels', [
                'connected' => 31,
                'included' => 30,
                'billed' => 1,
                'bills_extra' => false,
                'must_review' => true,
            ]),
        ));
});

test('the billing tab keeps the stored part and every Stripe key when Stripe fails', function (): void {
    $this->user->account->forceFill(['stripe_id' => 'cus_down'])->save();
    $stripe = fakeStripeReads(down: true);

    $profile = $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']));

    expect($stripe->requests)->toBe(0);

    $profile->assertInertia(fn (AssertableInertia $page) => $page
        ->missing('billing')
        ->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->missing('overview')
                ->where('billing.account.stripe_id', 'cus_down')
                ->where('billing.stripe.cards', [])
                ->where('billing.stripe.discount', null)
                ->where('billing.stripe.used_discounts', [])
                ->where('billing.stripe.invoices', [])
                ->whereNot('billing.stripe.error', null),
        ),
    );
});

test('the activity tab shows admin history and sessions', function (): void {
    app(RecordAction::class)->execute($this->admin, ActionType::BlockUser, $this->user, ['reason' => 'Spam']);
    $this->freezeSecond();
    config(['session.driver' => 'database', 'session.lifetime' => 120]);
    $lastActivity = now()->subHour();
    DB::table('sessions')->insert(['id' => 'sess-2', 'user_id' => $this->user->id, 'ip_address' => '198.51.100.2', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => $lastActivity->timestamp]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload
                ->where('activity.history.0.event', 'user.blocked')
                ->where('activity.history.0.causer_name', 'Admin')
                ->where('activity.history.0.reason', 'Spam')
                ->where('activity.sessions.0.ip', '198.51.100.2')
                ->where('activity.sessions.0.id', hash('sha256', 'sess-2'))
                ->where('activity.sessions.0.last_active', $lastActivity->toIso8601String()),
        ));
});

test('the user profile supplies overview data for an unknown tab in the URL', function (): void {
    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'secrets']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('overview')->missing('billing'));
});

test('the workspaces tab names the features a channel lacks a scope for', function (): void {
    gateFeature(Platform::Threads, GatedFeature::ThreadReplies, ['threads_manage_replies']);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Threads, 'scopes' => ['threads_basic', 'threads_content_publish', 'threads_manage_insights'], 'position' => 1]);
    SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Threads, 'scopes' => ['threads_basic', 'threads_content_publish', 'threads_manage_insights', 'threads_manage_replies'], 'position' => 2]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.channels.0.missing_permissions', ['thread_replies'])
                ->where('workspaces.workspaces.0.channels.1.missing_permissions', []),
        ));
});

test('the activity tab lists the updates the user opened with their reaction', function (): void {
    $liked = ChangelogEntry::factory()->create(['title' => 'Polls on X']);
    $opened = ChangelogEntry::factory()->create(['title' => 'Reel covers']);
    $disliked = ChangelogEntry::factory()->create(['title' => 'Old feature']);
    ChangelogEntryView::factory()->create(['user_id' => $this->user->id, 'changelog_entry_id' => $disliked->id, 'reaction' => Reaction::Dislike, 'created_at' => now()->subDays(2)]);
    ChangelogEntryView::factory()->create(['user_id' => $this->user->id, 'changelog_entry_id' => $opened->id, 'created_at' => now()->subDay()]);
    ChangelogEntryView::factory()->create(['user_id' => $this->user->id, 'changelog_entry_id' => $liked->id, 'reaction' => Reaction::Like]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload
                ->where('activity.changelog.opened', 3)
                ->where('activity.changelog.liked', 1)
                ->where('activity.changelog.disliked', 1)
                ->where('activity.changelog.entries.0.title', 'Polls on X')
                ->where('activity.changelog.entries.0.reaction', 'like')
                ->missing('activity.changelog.entries.0.body_html')
                ->missing('activity.changelog.entries.0.entry')
                ->where('activity.changelog.entries.1.title', 'Reel covers')
                ->where('activity.changelog.entries.1.reaction', null)
                ->where('activity.changelog.entries.2.reaction', 'dislike'),
        ));
});

test('the workspaces tab marks a workspace the user only belongs to and leaves accepted invitations out', function (): void {
    $other = workspaceOwner(['name' => 'Ada'], ['name' => 'Ada Co']);
    $other->currentWorkspace->members()->attach($this->user->id, membershipPivot('member'));
    Invite::factory()->create(['account_id' => $this->user->account_id, 'email' => 'pending@example.test']);
    Invite::factory()->create(['account_id' => $this->user->account_id, 'email' => 'joined@example.test', 'accepted_at' => now()]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'workspaces',
            fn (AssertableInertia $reload) => $reload
                ->where('workspaces.workspaces.0.name', 'Ada Co')
                ->where('workspaces.workspaces.0.is_owner', false)
                ->where('workspaces.workspaces.1.name', 'Grace Co')
                ->where('workspaces.workspaces.1.is_owner', true)
                ->has('workspaces.pending_invites', 1)
                ->where('workspaces.pending_invites.0.email', 'pending@example.test'),
        ));
});

test('the billing tab of an account without a current subscription reads the saved cards and the discount of its other live subscription', function (): void {
    config(['cashier.secret' => 'sk_test_fake']);
    $this->user->account->forceFill(['stripe_id' => 'cus_former'])->save();
    subscribeAccount($this->user->account, ['type' => 'legacy', 'stripe_id' => 'sub_legacy']);
    ApiRequestor::setHttpClient(new class implements ClientInterface
    {
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $body = match (Uri::of($absUrl)->path()) {
                'v1/subscriptions/sub_legacy' => ['id' => 'sub_legacy', 'object' => 'subscription', 'discounts' => [[
                    'id' => 'di_legacy',
                    'object' => 'discount',
                    'coupon' => ['id' => 'LOYAL', 'object' => 'coupon', 'name' => 'Loyalty', 'percent_off' => 20, 'amount_off' => null, 'duration' => 'forever'],
                    'promotion_code' => null,
                    'start' => now()->subMonth()->timestamp,
                    'end' => null,
                ]]],
                'v1/payment_methods', 'v1/customers/cus_former/payment_methods' => ['object' => 'list', 'has_more' => false, 'url' => '/v1/payment_methods', 'data' => [[
                    'id' => 'pm_saved',
                    'object' => 'payment_method',
                    'customer' => 'cus_former',
                    'type' => 'card',
                    'card' => ['brand' => 'mastercard', 'last4' => '4444', 'exp_month' => 1, 'exp_year' => 2040],
                ]]],
                default => ['object' => 'list', 'data' => [], 'has_more' => false, 'url' => '/v1/invoices'],
            };

            return [json_encode($body), 200, []];
        }
    });

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.subscription', null)
                ->where('billing.stripe.error', null)
                ->has('billing.stripe.cards', 1)
                ->where('billing.stripe.cards.0.brand', 'mastercard')
                ->where('billing.stripe.cards.0.last4', '4444')
                ->where('billing.stripe.cards.0.is_default', false)
                ->where('billing.stripe.discount.name', 'Loyalty')
                ->where('billing.stripe.discount.value', '20%'),
        ));
});

test('the billing tab names the plan interval and reads nothing from Stripe without a customer', function (): void {
    Plan::query()->where('slug', Slug::Socials)->firstOrFail()->update(['stripe_yearly_price_id' => 'price_socials_year']);
    subscribeAccount($this->user->account, ['stripe_price' => 'price_socials_year']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.subscription.interval', Interval::Yearly->value)
                ->where('billing.stripe', null),
        ));
});

test('a user without an account has no billing and no health', function (): void {
    $this->user->forceFill(['account_id' => null])->saveQuietly();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.health', null)
            ->reloadOnly('billing', fn (AssertableInertia $reload) => $reload->where('billing.account', null)));
});

test('the posts tab counts a draft without a channel apart from the networks', function (): void {
    Post::factory()->draft()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'social_account_id' => null, 'platform' => null, 'content_type' => null]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'posts']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'posts',
            fn (AssertableInertia $reload) => $reload
                ->where('posts.total', 1)
                ->where('posts.by_status.draft', 1)
                ->where('posts.by_network.0.platform', BuildPosts::NO_PLATFORM),
        ));
});

test('the activity tab keeps only the latest admin actions', function (): void {
    $record = app(RecordAction::class);

    $actions = BuildActivity::HISTORY_LIMIT + 1;

    foreach (range(1, $actions) as $action) {
        $this->travelTo(now()->addMinute());
        $record->execute($this->admin, ActionType::BlockUser, $this->user, ['reason' => "Reason {$action}"]);
    }

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload
                ->has('activity.history', BuildActivity::HISTORY_LIMIT)
                ->where('activity.history.0.reason', "Reason {$actions}"),
        ));
});

test('a profile link to a tab opens it and loads its data right after the page', function (): void {
    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'workspaces']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'workspaces')
            ->missing('workspaces')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has('workspaces')
                ->missing('posts')));

    $this->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'nope']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('workspaces')
            ->missing('posts'));
});
