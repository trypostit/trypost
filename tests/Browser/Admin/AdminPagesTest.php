<?php

declare(strict_types=1);

use App\Enums\Changelog\Reaction;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Models\Account;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\ChangelogEntry;
use App\Models\ChangelogEntryView;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Stripe\ApiRequestor;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    $this->admin = admin(['name' => 'Admin']);
    $this->owner = workspaceOwner(['name' => 'Grace'], ['name' => 'Grace Co']);
    subscribeAccount($this->owner->account, ['stripe_price' => 'price_socials_monthly', 'created_at' => now()->subDays(40)]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $this->owner->current_workspace_id, 'platform' => Platform::X]);
    channelPostAt($channel, now()->subHour());
    Post::factory()->forAccount($channel)->failed()->create(['user_id' => $this->owner->id]);
    Offer::factory()->create(['slug' => 'spring-sale']);
    Invoice::factory()->refunded(1900)->create(['account_id' => $this->owner->account_id, 'customer_country' => 'BR']);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);
});

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

test('every admin page opens without a JavaScript error', function (string $route, array $parameters, string $content): void {
    $this->actingAs($this->admin);

    $page = visit(route($route, $parameters));

    waitFor($page, "@{$content}");
    $page->assertNoJavaScriptErrors();
})->with([
    'dashboard' => ['admin.dashboard', [], 'admin-dashboard'],
    'users' => ['admin.users.index', [], 'admin-users'],
    'posts' => ['admin.posts.index', [], 'admin-publishing'],
    'published posts' => ['admin.posts.index', ['tab' => 'published'], 'admin-published-posts'],
    'failed posts' => ['admin.posts.index', ['tab' => 'failed'], 'admin-failed-posts'],
    'networks' => ['admin.networks.index', [], 'admin-networks'],
    'quotas' => ['admin.quotas.index', [], 'admin-quotas'],
    'subscriptions' => ['admin.billing.subscriptions.index', [], 'admin-subscriptions'],
    'revenue' => ['admin.billing.revenue.index', [], 'admin-revenue'],
    'signup insights' => ['admin.billing.insights.index', [], 'admin-insights'],
    'people insights' => ['admin.users.insights.index', [], 'admin-user-insights'],
    'offers' => ['admin.billing.offers.index', [], 'admin-offers'],
]);

test('the quotas page shows the X read charges of the day next to what X counted', function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'operation' => Operation::XPostRead,
        'quantity' => 3,
        'unit_price_micros' => Operation::XPostRead->priceMicros(),
        'amount_micros' => -Operation::XPostRead->costMicros(3),
        'created_at' => now('UTC'),
    ]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.quotas.index'));

    waitForText($page, '@admin-quota-x-charges', '$0.015');
    $page->assertNoJavaScriptErrors();
});

test('the X charges table opens on the newest day', function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.quotas.index'));

    waitFor($page, '@admin-quota-x-charges-row-0');
    $dates = elementsMap($page, '@admin-quota-x-charges [data-testid$="-cell-date"]', 'element.textContent.trim()');

    expect($dates[0])->toBe(now('UTC')->isoFormat('LL'))
        ->and(count($dates))->toBeGreaterThan(1);
    $page->assertNoJavaScriptErrors();
});

test('each tab of a user page opens its content', function (): void {
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', $this->owner));
    waitFor($page, '@admin-user-overview');

    foreach (['workspaces', 'posts', 'integrations', 'billing', 'activity', 'overview'] as $tab) {
        $page->click("@admin-user-tab-{$tab}");
        waitFor($page, "@admin-user-{$tab}");
        waitForQueryParameter($page, 'tab', $tab);
    }

    $page->assertNoJavaScriptErrors();
});

test('the channels table opens on the channel with the most followers and links each channel to its profile', function (): void {
    $unnamed = SocialAccount::query()->where('workspace_id', $this->owner->current_workspace_id)->sole();
    $unnamed->update(['username' => null]);
    $instagram = SocialAccount::factory()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'platform' => Platform::Instagram,
        'username' => 'gracehopper',
    ]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $instagram->workspace_id,
        'social_account_id' => $instagram->id,
        'social_account_key' => $instagram->id,
        'network' => 'instagram',
        'platform' => Platform::Instagram,
        'platform_user_id' => $instagram->platform_user_id,
        'followers_count' => 5000,
    ]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'workspaces']));
    $table = "@admin-user-workspace-channels-{$this->owner->current_workspace_id}";

    waitForText($page, "{$table}-row-0 {$table}-cell-followers", '5,000');
    $page->assertAttribute("{$table}-header-followers", 'aria-sort', 'descending')
        ->assertAttribute("@admin-user-channel-profile-{$instagram->id}", 'href', 'https://instagram.com/gracehopper')
        ->assertAttribute("@admin-user-channel-profile-{$instagram->id}", 'target', '_blank')
        ->assertMissing("@admin-user-channel-profile-{$unnamed->id}")
        ->assertNoJavaScriptErrors();
});

test('the posts by network table sorts counts and names', function (): void {
    $instagram = SocialAccount::factory()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'platform' => Platform::Instagram,
    ]);
    Post::factory()->count(12)->forAccount($instagram)->published()->create(['user_id' => $this->owner->id]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'posts']));
    $firstNetwork = '@admin-user-posts-networks-row-0 @admin-user-posts-networks-cell-network';
    $networkHeading = '@admin-user-posts-networks-header-network';
    $postsHeading = '@admin-user-posts-networks-header-total';

    waitForText($page, $firstNetwork, 'Instagram');
    $page->assertAttribute($postsHeading, 'aria-sort', 'descending');

    $page->click('@admin-user-posts-networks-sort-total');
    waitForText($page, $firstNetwork, 'X');
    $page->assertAttribute($postsHeading, 'aria-sort', 'ascending');

    $page->click('@admin-user-posts-networks-sort-network');
    waitForText($page, $firstNetwork, 'Instagram');
    $page->assertAttribute($networkHeading, 'aria-sort', 'ascending')
        ->assertAttribute($postsHeading, 'aria-sort', 'none');

    $page->click('@admin-user-posts-networks-sort-network');
    waitForText($page, $firstNetwork, 'X');
    $page->assertAttribute($networkHeading, 'aria-sort', 'descending');

    $page->click('@admin-user-posts-networks-sort-total');
    waitForText($page, $firstNetwork, 'Instagram');
    $page->assertAttribute($postsHeading, 'aria-sort', 'descending')
        ->assertNoJavaScriptErrors();
});

test('the activity tab shows changelog views as read-only rows', function (): void {
    $entry = ChangelogEntry::factory()->create(['slug' => 'reel-covers', 'title' => 'Reel covers']);
    ChangelogEntryView::factory()->create([
        'user_id' => $this->owner->id,
        'changelog_entry_id' => $entry->id,
        'reaction' => Reaction::Like,
    ]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'activity']));
    waitFor($page, '@admin-user-changelog-reel-covers');
    $page->assertSeeIn('@admin-user-changelog-reel-covers', 'Reel covers')
        ->assertMissing('@admin-user-changelog-reel-covers button')
        ->assertSeeIn('@admin-user-changelog-reaction-reel-covers', 'Liked')
        ->assertNoJavaScriptErrors();
});

test('the overview links the Stripe customer to its dashboard', function (): void {
    $this->owner->account->forceFill(['stripe_id' => 'cus_admin_link'])->saveQuietly();
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', $this->owner));
    waitFor($page, '@admin-user-stripe-link');

    $page->assertAttribute('@admin-user-stripe-link', 'href', 'https://dashboard.stripe.com/customers/cus_admin_link')
        ->assertSeeIn('@admin-user-stripe-link', 'cus_admin_link')
        ->assertNoJavaScriptErrors();
});

test('an unknown profile tab opens the overview', function (): void {
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'unknown']));

    waitFor($page, '@admin-user-overview');
    $page->assertAttribute('@admin-user-tab-overview', 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

test('the billing tab of a user shows their card with its brand', function (): void {
    fakeStripeBilling($this->owner->account, cardBrand: 'visa');
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'billing']));
    waitForText($page, '@admin-user-billing-cards', 'Visa •••• 4242');
    waitForState($page, '@admin-user-billing-cards svg[fill="#1A1F71"]', 'true');

    $page->assertNoJavaScriptErrors();
});

test('billing distinguishes an ended subscription from an upcoming cancellation', function (string $status, int $days, string $label): void {
    $this->owner->account->subscription(Account::SUBSCRIPTION_NAME)->update([
        'stripe_status' => $status,
        'ends_at' => now()->addDays($days),
    ]);

    $this->actingAs($this->admin);
    $page = visit(route('admin.users.show', ['user' => $this->owner, 'tab' => 'billing']));
    waitFor($page, '@admin-user-billing-plan');

    $page->assertSeeIn('@admin-user-billing-plan', $label)->assertNoJavaScriptErrors();
})->with([
    'already ended' => [StripeSubscription::STATUS_CANCELED, -3, 'Canceled'],
    'still in the grace period' => [StripeSubscription::STATUS_ACTIVE, 3, 'Cancelling'],
]);

test('the sidebar moves between the admin pages', function (): void {
    $this->actingAs($this->admin);

    $page = visit(route('admin.dashboard'));
    waitFor($page, '@admin-sidebar');

    $page->click('@admin-nav-networks');
    waitForPath($page, route('admin.networks.index', absolute: false));
    waitFor($page, '@admin-networks');

    $page->click('@admin-nav-offers');
    waitForPath($page, route('admin.billing.offers.index', absolute: false));
    waitFor($page, '@admin-offers');

    $page->assertNoJavaScriptErrors();
});

test('a scheduled post that never went out sends the dashboard to Horizon as a full page', function (): void {
    Post::factory()->forAccount(SocialAccount::factory()->create())->scheduled()->create(['scheduled_at' => now()->subHour()]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.dashboard'));
    waitFor($page, '@admin-attention-overdue');

    $page->assertAttribute('@admin-attention-overdue-link', 'href', route('horizon.index'))
        ->assertMissing('@admin-attention-clear')
        ->assertNoJavaScriptErrors();
});

test('the signup insights show the time to subscribe in hours past an hour and under two days', function (): void {
    $this->travelTo(now()->subDays(2));
    $owner = workspaceOwner(['name' => 'Quick Quinn'], ['name' => 'Quinn Co']);
    $this->travelBack();
    subscribeAccount($owner->account, ['stripe_price' => 'price_socials_monthly', 'created_at' => $owner->created_at->addHours(25)]);
    $this->owner->account->subscriptions()->delete();
    $this->actingAs($this->admin);

    $page = visit(route('admin.billing.insights.index'));

    waitForText($page, '@admin-stat-insights-time', '25 h');
    $page->assertNoJavaScriptErrors();
});

test('the people insights load each tab when it opens and keep it in the URL', function (): void {
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.insights.index'));
    waitFor($page, '@admin-user-insights-overview');

    $page->click('@admin-user-insights-tab-top');
    waitForQueryParameter($page, 'tab', 'top');
    waitForText($page, '@admin-user-insights-top-accounts', 'Grace');

    $page->click('@admin-user-insights-tab-churn');
    waitForQueryParameter($page, 'tab', 'churn');
    waitFor($page, '@admin-user-insights-churn');

    $page->assertNoJavaScriptErrors();
});

test('a user profile shows the account health', function (): void {
    $this->actingAs($this->admin);

    $page = visit(route('admin.users.show', $this->owner));

    waitFor($page, '@admin-user-health');
    waitForText($page, '@admin-user-health', 'Posts in 30 days');
    $page->assertNoJavaScriptErrors();
});

test('the churn tab of the subscriptions opens from its tab and keeps it in the URL', function (): void {
    $leaver = workspaceOwner(['name' => 'Leaver Lou'], ['name' => 'Lou Co']);
    subscribeAccount($leaver->account, ['stripe_price' => 'price_socials_monthly', 'stripe_status' => StripeSubscription::STATUS_CANCELED, 'created_at' => now()->subDays(40), 'ends_at' => now()->subDays(2)]);
    $this->actingAs($this->admin);

    $page = visit(route('admin.billing.subscriptions.index'));
    waitFor($page, '@admin-subscriptions-overview');

    $page->click('@admin-subscriptions-tab-churn');
    waitFor($page, '@admin-subscriptions-churn');
    waitForQueryParameter($page, 'tab', 'churn');
    waitForText($page, '@admin-subscriptions-canceled', 'Leaver Lou');

    $page->assertNoJavaScriptErrors();
});

test('the overview shows the MRR after coupons as unread when Stripe is down', function (): void {
    fakeStripeReads(down: true);
    $this->actingAs($this->admin);

    $page = visit(route('admin.billing.subscriptions.index'));
    waitForText($page, '@admin-stat-subs-mrr-net', "Couldn't read Stripe");

    $page->assertSeeIn('@admin-stat-subs-mrr-net-value', '—')
        ->assertNoJavaScriptErrors();
});
