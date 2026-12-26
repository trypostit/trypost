<?php

declare(strict_types=1);

use App\Enums\Analytics\PublicationContentType;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\Locale;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

function workspaceInsightsTestIdSelector(string $testId): string
{
    return json_encode("[data-testid=\"{$testId}\"]");
}

function clickWorkspaceInsightsTestIdUntilDialogOpens(mixed $page, string $testId): void
{
    $selector = workspaceInsightsTestIdSelector($testId);

    $page->script(<<<JS
        (async () => {
            for (let attempt = 0; attempt < 100; attempt++) {
                if (document.querySelector('[role="dialog"]')) return;
                if (attempt % 10 === 0) document.querySelector({$selector}).click();
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
        })();
    JS);
}

/**
 * @return list<string>
 */
function workspaceInsightsSectionTitles(mixed $page, ?string $withinTestId = null): array
{
    $scope = $withinTestId === null ? '' : "[data-testid=\"{$withinTestId}\"] ";
    $selector = json_encode("{$scope}[data-testid=\"analytics-section-title\"]");

    return $page->script("Array.from(document.querySelectorAll({$selector})).map((heading) => heading.textContent.trim())");
}

function workspaceInsightsInnerText(mixed $page, string $testId): ?string
{
    $selector = workspaceInsightsTestIdSelector($testId);

    return $page->script("document.querySelector({$selector})?.innerText ?? null");
}

/**
 * @return array{left: float, right: float, top: float, bottom: float, width: float, height: float}|null
 */
function workspaceInsightsRect(mixed $page, string $testId): ?array
{
    $selector = workspaceInsightsTestIdSelector($testId);

    return $page->script(<<<JS
        (() => {
            const element = document.querySelector({$selector});
            if (!element) return null;
            const { left, right, top, bottom, width, height } = element.getBoundingClientRect();

            return { left, right, top, bottom, width, height };
        })();
    JS);
}

function workspaceInsightsHasNoHorizontalOverflow(mixed $page): bool
{
    return $page->script('document.documentElement.scrollWidth <= window.innerWidth + 2');
}

function workspaceInsightsScrollerScrolls(mixed $page): bool
{
    return $page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="app-layout-scroller"]');

            return ['auto', 'scroll'].includes(getComputedStyle(scroller).overflowY) && scroller.scrollHeight > scroller.clientHeight;
        })();
    JS);
}

function workspaceInsightsSpaceBelowLastSection(mixed $page): float
{
    return $page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="app-layout-scroller"]');
            const lastSection = Array.from(document.querySelectorAll('[data-testid="analytics-section"]')).at(-1);

            return scroller.scrollHeight - (lastSection.getBoundingClientRect().bottom - scroller.getBoundingClientRect().top + scroller.scrollTop);
        })();
    JS);
}

function workspaceInsightsHeaderSticksWhenScrolled(mixed $page): bool
{
    return $page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="app-layout-scroller"]');
            scroller.scrollTop = scroller.scrollHeight;
            const header = document.querySelector('[data-testid="analytics-page-header"]');
            const toolbar = document.querySelector('[data-testid="analytics-toolbar"]');
            const top = scroller.getBoundingClientRect().top;
            const stuck = scroller.scrollTop > 0 && Math.abs(header.getBoundingClientRect().top - top) <= 1 && toolbar.getBoundingClientRect().bottom > top;
            scroller.scrollTop = 0;

            return stuck;
        })();
    JS);
}

/**
 * @return array{before: int, during: list<int>, after: int}
 */
function workspaceInsightsChartWidthsAroundSidebarToggle(mixed $page): array
{
    return $page->script(<<<'JS'
        (async () => {
            const chart = () => document.querySelector('[data-testid="accounts-unovis-bar-chart"] [data-vis-xy-container]');
            const before = chart().getBoundingClientRect().width;
            document.querySelector('[data-testid="sidebar-footer-toggle"]').click();
            const during = [];
            const started = performance.now();
            while (performance.now() - started < 180) {
                await new Promise((resolve) => requestAnimationFrame(resolve));
                during.push(Math.round(chart().getBoundingClientRect().width));
            }
            await new Promise((resolve) => setTimeout(resolve, 600));
            return { before: Math.round(before), during, after: Math.round(chart().getBoundingClientRect().width) };
        })();
    JS);
}

function workspaceInsightsBrowserUser(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    return $user->fresh();
}

test('workspace dashboard separates accounts and switches follower and post chart modes', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    foreach ([['first', 120], ['second', 30]] as [$username, $followers]) {
        $account = SocialAccount::factory()->create([
            'workspace_id' => $workspace->id,
            'platform' => Platform::Instagram,
            'username' => $username,
        ]);
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'platform_user_id' => $account->platform_user_id,
            'account_username' => $username,
            'date' => now()->subDay()->toDateString(),
            'followers_count' => $followers,
        ]);
        $publication = AnalyticsPublication::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'account_username' => $username,
            'provider_published_at' => now()->subDays(10)->setTime(10, 0),
        ]);
        AnalyticsPublicationDailySnapshot::factory()->create([
            'publication_id' => $publication->id,
            'reactions_count' => $followers,
            'comments_count' => 1,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-summary-followers');

    $page->assertVisible('@analytics-summary-followers');

    expect(workspaceInsightsSectionTitles($page))->toBe(['Summary', 'Top 5 Posts', 'Performance', 'Followers', 'Posts', 'Posting activity']);

    $page->assertSee('@first')
        ->assertSee('@second')
        ->assertSee('Top 5 Posts')
        ->assertPresent('@analytics-top-post')
        ->assertPresent('@header-icon')
        ->assertPresent('@insights-range-caption')
        ->assertSeeIn('[data-testid="insights-range-caption"] [data-testid="analytics-range-previous"]', 'vs')
        ->assertSeeIn('[data-testid="analytics-performance-caption"] [data-testid="analytics-range-previous"]', 'vs')
        ->assertSee('Performance')
        ->assertPresent('@accounts-unovis-bar-chart')
        ->hover('[data-testid="analytics-account-bar"] >> nth=0')
        ->assertPresent('@analytics-tooltip-avatar')
        ->click('@followers-line')
        ->assertVisible('@followers-unovis-chart')
        ->click('@followers-growth')
        ->assertPresent('@accounts-unovis-bar-chart')
        ->assertAttribute('@posts-bar', 'aria-pressed', 'true')
        ->assertAttribute('@posts-stacked', 'aria-pressed', 'false')
        ->assertPresent('@accounts-unovis-bar-chart')
        ->click('@posts-stacked')
        ->assertVisible('@posts-unovis-chart')
        ->assertScript('document.querySelector("[data-testid=posts-unovis-chart]").textContent.includes("Posts")', false)
        ->hover('[data-testid="analytics-post-bar"] >> nth=0');
    waitFor($page, '@analytics-tooltip-total');

    $page->assertSeeIn('@analytics-tooltip-total', 'Total Posts')
        ->assertSeeIn('@analytics-tooltip-total', '2')
        ->assertPresent('@analytics-tooltip-avatar')
        ->click('@top-comments');

    expect(workspaceInsightsScrollerScrolls($page))->toBeTrue()
        ->and(workspaceInsightsSpaceBelowLastSection($page))->toBeGreaterThanOrEqual(24)
        ->and(workspaceInsightsHeaderSticksWhenScrolled($page))->toBeTrue();

    $page->resize(375, 812);

    expect(workspaceInsightsRect($page, 'analytics-page-header')['top'] ?? null)->toBeGreaterThan(workspaceInsightsRect($page, 'app-sidebar-trigger')['bottom'] ?? null)
        ->and(workspaceInsightsHasNoHorizontalOverflow($page))->toBeTrue();

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('workspace dashboard explains the empty state without inventing follower totals', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-empty-state');

    $page->assertVisible('@analytics-empty-state')
        ->assertPresent('@app-layout-content')
        ->assertPresent('@analytics-toolbar')
        ->assertMissing('@analytics-summary')
        ->assertSee('Turn your posts into insights')
        ->assertSee('Understand your performance and spot opportunities without the guesswork.')
        ->assertCount('@analytics-empty-tile', 7)
        ->assertPresent('@analytics-empty-summary')
        ->assertPresent('@analytics-empty-top-posts')
        ->assertPresent('@analytics-empty-metrics')
        ->assertCount('[data-testid="analytics-empty-top-posts"] > *', 5);

    expect(workspaceInsightsSectionTitles($page, 'analytics-empty-preview'))->toBe(['Summary', 'Top 5 Posts', 'Metrics'])
        ->and(trim(preg_replace('/\s+/u', ' ', (string) workspaceInsightsInnerText($page, 'analytics-empty-summary'))))->toBe('Likes Comments Impressions Engagement rate');

    $page->click('@analytics-empty-connect');

    waitFor($page, '@connect-channel-dialog');

    $page->assertVisible('@connect-channel-dialog')
        ->resize(375, 812);

    expect(workspaceInsightsHasNoHorizontalOverflow($page))->toBeTrue();

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('the empty insights hero explains pending data once a channel is connected', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    SocialAccount::factory()->instagram()->create(['workspace_id' => $workspace->id]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-empty-state');

    $page->assertVisible('@analytics-empty-state')
        ->assertSee('Your analytics history is being prepared')
        ->assertDontSee('Turn your posts into insights')
        ->assertMissing('@analytics-empty-connect')
        ->assertPresent('@analytics-empty-metrics')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('the custom preset opens the calendar with quick ranges that apply a custom range', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create(['locale' => Locale::PortugueseBrazil]);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $workspace->id]);

    $latestDay = now()->subMonths(3)->startOfDay();
    $firstDay = $latestDay->subMonths(6);

    foreach ([$firstDay, $latestDay] as $date) {
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => $account->platform,
            'network' => $account->platform->network(),
            'platform_user_id' => $account->platform_user_id,
            'date' => $date->toDateString(),
            'followers_count' => 100,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights', ['start' => $firstDay->toDateString(), 'end' => $firstDay->addMonth()->toDateString()]));
    waitFor($page, '@insights-range-custom');

    $page->assertMissing('@date-range-picker-trigger')
        ->assertAttribute('@insights-range-custom', 'aria-pressed', 'true')
        ->assertAttribute('[data-testid="insights-range-presets"] [role=group]', 'aria-label', 'Período')
        ->assertPresent('@insights-range-custom');
    clickWorkspaceInsightsTestIdUntilDialogOpens($page, 'insights-range-custom');

    $page->assertPresent('[role=dialog]')
        ->assertSeeIn('@date-range-preset-last_7_days', __('common.date_range_picker.last_7_days', [], 'pt-BR'))
        ->click('@date-range-preset-last_7_days');
    waitForQueryParameter($page, 'start', $latestDay->subDays(6)->toDateString());

    $page->assertQueryStringHas('range', 'custom')
        ->assertQueryStringHas('start', $latestDay->subDays(6)->toDateString())
        ->assertQueryStringHas('end', $latestDay->toDateString())
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('a range preset on the workspace dashboard reloads with that range', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $workspace->id]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now('UTC')->toDateString(),
        'followers_count' => 100,
    ]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@insights-range-7d');

    $page->click('@insights-range-7d');
    waitForQueryParameter($page, 'range', '7d');

    $page->assertQueryStringHas('range', '7d')
        ->assertAttribute('@insights-range-7d', 'aria-pressed', 'true')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('dashboard refreshes when the first analytics snapshot arrives after opening the page', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $workspace->id]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-empty-state');
    $page->assertVisible('@analytics-empty-state');

    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now('UTC')->toDateString(),
        'followers_count' => 123,
    ]);

    waitFor($page, '@analytics-summary-followers');

    $page->assertVisible('@analytics-summary-followers')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('import progress disappears when a running backfill stops without navigating away', function (SyncStatus $status): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->tiktok()->create(['workspace_id' => $workspace->id]);
    $state = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($account),
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Running,
    ]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-import-coverage');
    $page->assertVisible('@analytics-import-coverage');

    if ($status === SyncStatus::Paused) {
        config(['trypost.platforms.tiktok.scopes' => ['user.info.basic', 'video.publish', 'video.upload']]);
        $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
        expect($state->refresh()->status)->toBe(SyncStatus::Paused);
    } else {
        $state->update(['status' => $status]);
    }

    waitForGone($page, '@analytics-import-coverage');

    $page->assertMissing('@analytics-import-coverage')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
})->with(['completed' => SyncStatus::Complete, 'paused' => SyncStatus::Paused]);

test('follower chart localizes tooltip values and names accounts without usernames', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create(['locale' => Locale::PortugueseBrazil]);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => Platform::InstagramFacebook,
        'username' => null,
        'display_name' => null,
    ]);

    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => Platform::InstagramFacebook,
        'network' => Platform::InstagramFacebook->network(),
        'platform_user_id' => $account->platform_user_id,
        'account_display_name' => null,
        'account_username' => null,
        'date' => now('UTC')->subDays(3)->toDateString(),
        'followers_count' => 1234,
    ]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));

    $page->assertPresent('@accounts-unovis-bar-chart')
        ->assertSee('Instagram')
        ->assertDontSee('instagram-facebook')
        ->hover('[data-testid="analytics-account-bar"] >> nth=0');

    expect(workspaceInsightsInnerText($page, 'analytics-chart-tooltip'))->toContain('1.234');

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('workspace dashboard abbreviates large percentage changes in the user locale', function (Locale $locale, string $expectedChange): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create(['locale' => $locale]);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => Platform::Instagram,
    ]);

    $rangeEnd = now()->subDays(20)->startOfDay();
    $rangeStart = $rangeEnd->subDays(11);

    foreach ([[$rangeStart->subDays(11)->setTime(10, 0), 1], [$rangeEnd->setTime(10, 0), 1866]] as [$publishedAt, $reactions]) {
        $publication = AnalyticsPublication::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'provider_published_at' => $publishedAt,
        ]);
        AnalyticsPublicationDailySnapshot::factory()->create([
            'publication_id' => $publication->id,
            'reactions_count' => $reactions,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights', ['start' => $rangeStart->toDateString(), 'end' => $rangeEnd->toDateString()]));
    waitFor($page, '@analytics-summary-reactions-change');

    expect(workspaceInsightsInnerText($page, 'analytics-summary-reactions-change'))->toContain($expectedChange);

    $page->assertDontSee('+186500%')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
})->with([
    'Portuguese' => [Locale::PortugueseBrazil, "+186,5\u{00A0}mil%"],
]);

test('the channel filter offers to connect a channel when the workspace has none', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-channel-filter');

    $page->click('@analytics-channel-filter');
    waitFor($page, '@analytics-channel-connect');

    $page->assertSeeIn('@analytics-channel-connect', __('channels.connect'))
        ->click('@analytics-channel-connect');
    waitFor($page, '@connect-channel-dialog');

    $page->assertVisible('@connect-channel-dialog')->assertNoJavaScriptErrors();
});

test('on a phone the workspace insights range presets collapse into a dropdown', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $workspace->id]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now('UTC')->toDateString(),
        'followers_count' => 100,
    ]);

    $this->actingAs($user);
    $page = visit(route('app.insights'))->resize(390, 844);
    waitFor($page, '@insights-range-mobile-trigger');

    expect(workspaceInsightsRect($page, 'insights-range-7d')['height'] ?? null)->toBe(0);

    $page->assertSeeIn('@insights-range-mobile-trigger', '30 Days')
        ->click('@insights-range-mobile-trigger');
    waitFor($page, '@insights-range-mobile-30d-check');

    $page->assertPresent('@insights-range-mobile-30d-check')
        ->assertMissing('@insights-range-mobile-7d-check')
        ->click('@insights-range-mobile-7d');
    waitForQueryParameter($page, 'range', '7d');

    $page->assertQueryStringHas('range', '7d')
        ->assertSeeIn('@insights-range-mobile-trigger', '7 Days')
        ->assertNoJavaScriptErrors();
});

test('the custom range calendar opens under the presets, from their edge, on desktop and as a bottom sheet on a phone', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $user->current_workspace_id]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $user->current_workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now('UTC')->subDays(40)->toDateString(),
        'followers_count' => 100,
    ]);
    $this->actingAs($user);

    $page = visit(route('app.insights'))->resize(1440, 900);
    waitFor($page, '@insights-range-custom');
    $page->click('@insights-range-custom');
    waitFor($page, '[data-slot="popover-content"]');

    $alignment = $page->script(<<<'JS'
        (() => {
            const presets = document.querySelector('[data-testid="insights-range-presets-group"]').getBoundingClientRect();
            const calendar = document.querySelector('[data-slot="popover-content"]').getBoundingClientRect();

            return { offset: Math.abs(calendar.left - presets.left), below: calendar.top >= presets.bottom };
        })()
    JS);

    expect($alignment['offset'])->toBeLessThanOrEqual(2)
        ->and($alignment['below'])->toBeTrue();
    $page->assertNoJavaScriptErrors();

    $phone = visit(route('app.insights'))->resize(390, 844);
    waitFor($phone, '@insights-range-mobile-trigger');
    $phone->click('@insights-range-mobile-trigger');
    waitFor($phone, '@insights-range-mobile-custom');
    $phone->click('@insights-range-mobile-custom');
    waitForState($phone, '@date-range-picker-sheet', 'element.getBoundingClientRect().bottom >= window.innerHeight - 1');

    $sheet = $phone->script(<<<'JS'
        (() => {
            const sheet = document.querySelector('[data-testid="date-range-picker-sheet"]').getBoundingClientRect();

            return {
                fullWidth: Math.round(sheet.left) === 0 && Math.round(sheet.right) === window.innerWidth,
                hasCalendar: Boolean(document.querySelector('[data-testid="date-range-picker-sheet"] [data-slot="range-calendar-grid"]')),
                noPopover: !document.querySelector('[data-slot="popover-content"]'),
            };
        })()
    JS);

    expect($sheet)->toBe(['fullWidth' => true, 'hasCalendar' => true, 'noPopover' => true])
        ->and(workspaceInsightsHasNoHorizontalOverflow($phone))->toBeTrue();
    $phone->assertNoJavaScriptErrors();
});

test('charts keep their width while the sidebar animates and resize once it settles', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => Platform::Instagram,
        'username' => 'first',
    ]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => Platform::Instagram,
        'network' => Platform::Instagram->network(),
        'platform_user_id' => $account->platform_user_id,
        'account_username' => 'first',
        'date' => now()->subDay()->toDateString(),
        'followers_count' => 120,
    ]);

    $this->actingAs($user);
    $page = visit(route('app.insights'))->resize(1440, 900);
    waitFor($page, '@accounts-unovis-bar-chart');
    waitFor($page, '@sidebar-footer-toggle');

    $widths = workspaceInsightsChartWidthsAroundSidebarToggle($page);

    expect(array_unique($widths['during']))->toBe([$widths['before']])
        ->and($widths['after'])->toBeGreaterThan($widths['before']);
    $page->assertNoJavaScriptErrors();
});

test('top posts name the network each post went out on and leave the post type out', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();
    $workspace = $user->currentWorkspace;
    $publications = [];

    foreach ([
        'reel' => [Platform::Instagram, PublicationContentType::Reel],
        'image' => [Platform::Instagram, PublicationContentType::Image],
        'tiktok' => [Platform::TikTok, PublicationContentType::Video],
    ] as $key => [$platform, $contentType]) {
        $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => $platform]);
        $publications[$key] = AnalyticsPublication::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => $platform,
            'network' => $platform->network(),
            'content_type' => $contentType,
            'provider_published_at' => now()->subDays(3)->setTime(10, 0),
        ]);
        AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publications[$key]->id, 'reactions_count' => 10]);
    }

    $verified = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id, 'meta' => ['x_verified_type' => 'blue']]);
    $publications['x'] = AnalyticsPublication::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $verified->id,
        'social_account_key' => $verified->id,
        'platform' => Platform::X,
        'network' => Platform::X->network(),
        'provider_published_at' => now()->subDays(3)->setTime(10, 0),
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publications['x']->id, 'reactions_count' => 10]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, "@analytics-top-post-published-via-{$publications['reel']->id}");

    $page->assertSeeIn("@analytics-top-post-published-via-{$publications['reel']->id}", 'Published via')
        ->assertSeeIn("@analytics-top-post-published-via-{$publications['reel']->id}", 'Instagram')
        ->assertSeeIn("@analytics-top-post-published-via-{$publications['tiktok']->id}", 'TikTok')
        ->assertPresent("[data-testid=\"analytics-top-post-channel\"] [data-testid=\"channel-avatar-verified-{$verified->id}\"]")
        ->assertMissing("[data-testid=\"analytics-top-post-channel\"] [data-testid=\"channel-avatar-verified-{$publications['tiktok']->social_account_id}\"]")
        ->assertScript("document.querySelectorAll('[data-testid=\"analytics-section\"] [data-testid=\"channel-avatar-verified-{$verified->id}\"]').length >= 3", true)
        ->assertMissing("@analytics-top-post-type-{$publications['reel']->id}")
        ->assertDontSee('Published on the social network')
        ->assertNoJavaScriptErrors();
});

test('top posts show the post media from our bucket, a video by its cover frame', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();
    $workspace = $user->currentWorkspace;
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    $publications = [];

    foreach ([
        'video' => ['id' => 'video', 'path' => 'medias/reel.mp4', 'url' => 'https://cdn.trypost.test/medias/reel.mp4', 'type' => 'video', 'mime_type' => 'video/mp4'],
        'image' => ['id' => 'image', 'path' => 'medias/a.jpg', 'url' => 'http://trypost.test/storage/medias/a.jpg', 'type' => 'image', 'mime_type' => 'image/jpeg'],
    ] as $key => $media) {
        $post = Post::factory()->forAccount($account)->published()->create(['media' => [$media]]);
        $publications[$key] = AnalyticsPublication::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'post_id' => $post->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'preview_metadata' => ['thumbnail_url' => 'https://scontent.cdninstagram.com/expired.jpg?oe=6ACC450F'],
            'provider_published_at' => now()->subDays(3)->setTime(10, 0),
        ]);
        AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publications[$key]->id, 'reactions_count' => 10]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, "@analytics-top-post-video-{$publications['video']->id}");

    $page->assertAttribute("@analytics-top-post-video-{$publications['video']->id}", 'src', 'https://cdn.trypost.test/medias/reel.mp4#t=0.1')
        ->assertScript("Array.from(document.querySelectorAll('[data-testid=\"analytics-top-post\"] img')).map((image) => image.getAttribute('src')).includes('http://trypost.test/storage/medias/a.jpg')", true)
        ->assertNoJavaScriptErrors();
});

test('the range caption names each period in full at its edges', function (string $start, string $end, string $current, string $previous, Locale $locale = Locale::DEFAULT): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create(['locale' => $locale]);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    foreach ([$start, $end] as $day) {
        AnalyticsPublication::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'provider_published_at' => "{$day} 10:00:00",
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights', ['start' => $start, 'end' => $end]));
    waitFor($page, '@insights-range-caption');

    expect(workspaceInsightsInnerText($page, 'analytics-range-current'))->toBe($current)
        ->and(trim((string) $page->script('document.querySelector(\'[data-testid="insights-range-caption"] [data-testid="analytics-range-previous"]\')?.innerText ?? ""')))->toBe($previous);

    $page->assertNoJavaScriptErrors();
})->with([
    'one day' => ['2026-01-10', '2026-01-10', '10 Jan 2026', 'vs 9 Jan'],
    'a previous period across New Year' => ['2026-01-04', '2026-01-10', '4 – 10 Jan 2026', 'vs 28 Dec 2025 – 3 Jan 2026'],
    'periods across a month' => ['2026-10-02', '2026-10-08', '2 – 8 Oct 2026', 'vs 25 Sep – 1 Oct'],
    'in Portuguese' => ['2026-10-02', '2026-10-08', '2 – 8 out 2026', 'vs. 25 set – 1 out', Locale::PortugueseBrazil],
]);

test('on a phone the custom range applies the two days picked in its sheet', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);

    foreach (range(0, 40) as $daysAgo) {
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $workspace->id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'platform_user_id' => $account->platform_user_id,
            'date' => now('UTC')->subDays($daysAgo)->toDateString(),
            'followers_count' => 100,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'))->resize(390, 844);
    waitFor($page, '@insights-range-mobile-trigger');
    $page->click('@insights-range-mobile-trigger');
    waitFor($page, '@insights-range-mobile-custom');
    $page->click('@insights-range-mobile-custom');
    waitFor($page, '@date-range-picker-sheet [data-slot="range-calendar-trigger"]');

    $days = $page->script(<<<'JS'
        Array.from(document.querySelectorAll('[data-testid="date-range-picker-sheet"] [data-slot="range-calendar-trigger"]'))
            .filter((day) => !day.hasAttribute('data-disabled') && !day.hasAttribute('data-outside-view'))
            .slice(0, 2)
            .map((day) => day.dataset.value)
    JS);

    foreach ($days as $day) {
        $page->click("[data-testid=\"date-range-picker-sheet\"] [data-slot=\"range-calendar-trigger\"][data-value=\"{$day}\"]");
    }

    waitForQueryParameter($page, 'end', $days[1]);

    $page->assertQueryStringHas('range', 'custom')
        ->assertQueryStringHas('start', $days[0])
        ->assertQueryStringHas('end', $days[1])
        ->assertNoJavaScriptErrors();
});

test('on a phone the custom range stays off until the workspace has data', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);

    $this->actingAs($user);
    $page = visit(route('app.insights'))->resize(390, 844);
    waitFor($page, '@insights-range-mobile-trigger');
    $page->click('@insights-range-mobile-trigger');
    waitFor($page, '@insights-range-mobile-custom');

    $page->assertAttribute('@insights-range-mobile-custom', 'data-disabled', '')
        ->assertNoJavaScriptErrors();
});

test('the performance table shows ten channels per page, sorted across every page', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();

    foreach (range(1, 12) as $index) {
        $account = SocialAccount::factory()->create([
            'workspace_id' => $user->current_workspace_id,
            'platform' => Platform::Instagram,
            'username' => "channel{$index}",
            'display_name' => "Channel {$index}",
        ]);
        $publication = AnalyticsPublication::factory()->create([
            'workspace_id' => $user->current_workspace_id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'account_username' => "channel{$index}",
            'account_display_name' => "Channel {$index}",
            'provider_published_at' => now()->subDays(3)->setTime(10, 0),
        ]);
        AnalyticsPublicationDailySnapshot::factory()->create([
            'publication_id' => $publication->id,
            'reactions_count' => $index,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-performance-pagination');

    $page->assertCount('[data-testid^="analytics-performance-row-"]', 10)
        ->assertAttribute('@analytics-performance-page-1', 'aria-current', 'page')
        ->assertMissing('@analytics-performance-page-3')
        ->click('@analytics-performance-page-2');
    waitForCount($page, '[data-testid^="analytics-performance-row-"]', 2);

    $page->assertAttribute('@analytics-performance-page-2', 'aria-current', 'page')
        ->assertAttribute('@analytics-performance-page-next', 'disabled', '')
        ->click('@analytics-performance-sort-reactions');
    waitForCount($page, '[data-testid^="analytics-performance-row-"]', 10);

    $page->assertAttribute('@analytics-performance-page-1', 'aria-current', 'page')
        ->assertSeeIn('@analytics-performance-row-0', 'Channel 12')
        ->assertNoJavaScriptErrors();
});

test('the followers chart shows the twenty largest channels first and twenty more at each click', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();

    foreach (range(1, 45) as $index) {
        $account = SocialAccount::factory()->create([
            'workspace_id' => $user->current_workspace_id,
            'platform' => Platform::Instagram,
            'username' => "channel{$index}",
            'display_name' => "Channel {$index}",
        ]);
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $user->current_workspace_id,
            'social_account_id' => $account->id,
            'social_account_key' => $account->id,
            'platform' => Platform::Instagram,
            'network' => Platform::Instagram->network(),
            'platform_user_id' => $account->platform_user_id,
            'account_username' => "channel{$index}",
            'account_display_name' => "Channel {$index}",
            'date' => now()->subDay()->toDateString(),
            'followers_count' => $index * 100,
        ]);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitForCount($page, '@analytics-axis-channel', 20);

    $rows = collect(elementsMap($page, '@analytics-axis-channel', '[element.getBoundingClientRect().top, element.textContent.trim()]'))
        ->sortBy(fn (array $row): float => $row[0])
        ->map(fn (array $row): string => $row[1]);

    expect($rows->first())->toContain('Channel 45')
        ->and($rows->last())->toContain('Channel 26');

    $page->assertSeeIn('@analytics-account-bars-show-more', 'Show 20 more channels')
        ->click('@analytics-account-bars-show-more');
    waitForCount($page, '@analytics-axis-channel', 40);

    $page->assertSeeIn('@analytics-account-bars-show-more', 'Show 5 more channels')
        ->click('@analytics-account-bars-show-more');
    waitForCount($page, '@analytics-axis-channel', 45);

    $page->assertMissing('@analytics-account-bars-show-more')
        ->assertNoJavaScriptErrors();
});

function workspaceInsightsRankedChannel(User $user, int $index, int $postedDaysAgo): SocialAccount
{
    $account = SocialAccount::factory()->create([
        'workspace_id' => $user->current_workspace_id,
        'platform' => Platform::Instagram,
        'username' => "channel{$index}",
        'display_name' => "Channel {$index}",
    ]);
    $identity = [
        'workspace_id' => $user->current_workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => Platform::Instagram,
        'network' => Platform::Instagram->network(),
        'account_username' => "channel{$index}",
        'account_display_name' => "Channel {$index}",
    ];
    $publication = AnalyticsPublication::factory()->create([
        ...$identity,
        'provider_published_at' => now()->subDays($postedDaysAgo)->setTime(10, 0),
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publication->id, 'reactions_count' => $index]);
    AnalyticsAccountDailySnapshot::factory()->create([
        ...$identity,
        'platform_user_id' => $account->platform_user_id,
        'date' => now()->subDay()->toDateString(),
        'followers_count' => $index * 100,
    ]);

    return $account;
}

test('a poll that brings the same channels keeps the performance page and the extra bars', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();
    $followers = '[data-testid="analytics-section"]:has([data-testid="analytics-followers-about"])';

    foreach (range(1, 25) as $index) {
        workspaceInsightsRankedChannel($user, $index, 3);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-performance-pagination');

    $page->click('@analytics-performance-page-3')
        ->click("{$followers} [data-testid=\"analytics-account-bars-show-more\"]");
    waitForCount($page, '[data-testid^="analytics-performance-row-"]', 5);
    waitForCount($page, "{$followers} [data-testid=\"analytics-axis-channel\"]", 25);

    AnalyticsPublicationDailySnapshot::query()->update(['reactions_count' => 777]);
    waitForState($page, '@analytics-performance', "element.textContent.includes('777')", seconds: 40);

    $page->assertAttribute('@analytics-performance-page-3', 'aria-current', 'page')
        ->assertCount('[data-testid^="analytics-performance-row-"]', 5)
        ->assertCount("{$followers} [data-testid=\"analytics-axis-channel\"]", 25)
        ->assertNoJavaScriptErrors();
});

test('the performance table goes back to page one when a filter leaves other channels', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();

    foreach (range(1, 12) as $index) {
        workspaceInsightsRankedChannel($user, $index, $index > 10 ? 15 : 3);
    }

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-performance-pagination');

    $page->click('@analytics-performance-page-2');
    waitForCount($page, '[data-testid^="analytics-performance-row-"]', 2);

    $page->click('@insights-range-7d');
    waitForQueryParameter($page, 'range', '7d');
    waitForCount($page, '[data-testid^="analytics-performance-row-"]', 10);

    $page->assertMissing('@analytics-performance-pagination')
        ->assertNoJavaScriptErrors();
});

test('a channel without a number goes after the twenty channels with the most followers', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $user = workspaceInsightsBrowserUser();
    $followers = '[data-testid="analytics-section"]:has([data-testid="analytics-followers-about"])';

    foreach (range(1, 21) as $index) {
        workspaceInsightsRankedChannel($user, $index, 3);
    }

    $unmeasured = workspaceInsightsRankedChannel($user, 22, 3);
    AnalyticsAccountDailySnapshot::query()->where('social_account_id', $unmeasured->id)->update(['followers_count' => null]);

    $this->actingAs($user);
    $page = visit(route('app.insights'));
    waitForCount($page, "{$followers} [data-testid=\"analytics-axis-channel\"]", 20);

    $names = elementsMap($page, "{$followers} [data-testid=\"analytics-account-name\"]", 'element.textContent.trim()');

    expect($names)->toHaveCount(20)->not->toContain('Channel 22');
    $page->assertSeeIn("{$followers} [data-testid=\"analytics-account-bars-show-more\"]", 'Show 2 more channels')
        ->assertNoJavaScriptErrors();
});
