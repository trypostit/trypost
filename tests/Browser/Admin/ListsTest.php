<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Enums\SocialAccount\Platform;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;

test('an admin can open a user profile from the list', function (): void {
    $admin = admin(['name' => 'Admin']);
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $this->actingAs($admin);

    $page = visit(route('admin.users.index'));

    waitFor($page, "@admin-user-link-{$ada->id}");
    $page->click("@admin-user-link-{$ada->id}");

    waitForPath($page, route('admin.users.show', $ada, absolute: false));
    waitFor($page, '@admin-user-overview');
    $page->assertNoJavaScriptErrors();
});

test('the users list searches by name or email, keeps the search across tabs and clears it', function (): void {
    $this->actingAs(admin(['name' => 'Admin']));
    $ada = User::factory()->blocked()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@navy.test']);

    $page = visit(route('admin.users.index'));

    waitFor($page, "@admin-user-{$ada->id}");
    $page->fill('@header-search-input', 'navy.test');
    waitForGone($page, "@admin-user-{$ada->id}");
    waitFor($page, "@admin-user-{$grace->id}");
    waitForCondition($page, "location.search.includes('search=navy.test')");

    $page->click('@admin-users-filter-blocked');
    waitForGone($page, "@admin-user-{$grace->id}");
    waitFor($page, '@admin-users-empty');
    waitForCondition($page, "location.search.includes('status=blocked') && location.search.includes('search=navy.test')");

    $page->fill('@header-search-input', '');
    waitFor($page, "@admin-user-{$ada->id}");
    waitForCondition($page, "! location.search.includes('search=')");
    $page->assertNoJavaScriptErrors();
});

test('the users list filters by plan inside the tab picked', function (): void {
    $this->actingAs(admin(['name' => 'Admin']));
    $planId = Plan::where('slug', Slug::Socials)->value('id');
    $subscriber = User::factory()->create(['name' => 'Grace Hopper']);
    $subscriber->account->update(['plan_id' => $planId]);
    $blockedSubscriber = User::factory()->blocked()->create(['name' => 'Alan Turing']);
    $blockedSubscriber->account->update(['plan_id' => $planId]);
    $free = User::factory()->create(['name' => 'Ada Lovelace']);

    $page = visit(route('admin.users.index'));

    waitFor($page, "@admin-user-{$free->id}");
    $page->click('@admin-users-plan-trigger');
    $page->click('@admin-users-plan-option-with_plan');
    waitForGone($page, "@admin-user-{$free->id}");
    waitFor($page, "@admin-user-{$subscriber->id}");
    waitFor($page, "@admin-user-{$blockedSubscriber->id}");

    $page->click('@admin-users-filter-active');
    waitForGone($page, "@admin-user-{$blockedSubscriber->id}");
    waitFor($page, "@admin-user-{$subscriber->id}");
    waitForCondition($page, "location.search.includes('status=active') && location.search.includes('plan=with_plan')");
    $page->assertNoJavaScriptErrors();
});

test('the subscriptions list filters by status and searches the owner', function (): void {
    $this->actingAs(admin());
    $active = subscribeAccount(User::factory()->create(['name' => 'Active Owner'])->account, ['stripe_price' => 'price_socials_monthly']);
    $pastDue = subscribeAccount(User::factory()->create(['name' => 'Late Payer'])->account, ['stripe_price' => 'price_socials_monthly', 'stripe_status' => 'past_due']);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $page = visit(route('admin.billing.subscriptions.index', ['tab' => 'subscriptions']));

    waitFor($page, "@admin-subscription-{$active->id}");
    $page->click('@admin-subscriptions-filter-past_due');
    waitForGone($page, "@admin-subscription-{$active->id}");
    waitFor($page, "@admin-subscription-{$pastDue->id}");

    $page->click('@admin-subscriptions-filter-all');
    waitFor($page, "@admin-subscription-{$active->id}");
    $page->fill('@header-search-input', 'Active Owner');
    waitForGone($page, "@admin-subscription-{$pastDue->id}");
    waitFor($page, "@admin-subscription-{$active->id}");
    $page->assertNoJavaScriptErrors();
});

test('the publishing page follows the period picked', function (): void {
    $this->actingAs(admin());

    $page = visit(route('admin.posts.index'));

    waitFor($page, '@insights-range-7d');
    $page->click('@insights-range-7d');
    waitForCondition($page, "location.search.includes('range=7d')");
    waitFor($page, '@admin-publishing');
    $page->assertNoJavaScriptErrors();
});

test('the publishing chart groups a long period by week or month', function (int $days, string $title, string $firstTickFormat): void {
    $this->actingAs(admin(['timezone' => 'UTC']));
    $today = CarbonImmutable::now('UTC');
    Post::factory()->forAccount(SocialAccount::factory()->create(['platform' => Platform::X]))->published()->create(['published_at' => $today->subDays(3), 'publication_updated_at' => $today->subDays(3)]);

    $page = visit(route('admin.posts.index', ['range' => 'custom', 'start' => $today->subDays($days - 1)->toDateString(), 'end' => $today->toDateString()]));

    waitFor($page, '@admin-publishing-chart');
    waitForText($page, '@admin-publishing', $title);
    waitForText($page, '@admin-publishing-chart', $today->subDays($days - 1)->format($firstTickFormat));
    $page->assertNoJavaScriptErrors();
})->with([
    'weekly' => [120, 'Posts per week', 'm/d'],
    'monthly' => [300, 'Posts per month', 'M Y'],
]);

test('the publishing chart keeps its dates readable', function (int $days, int $width): void {
    $this->actingAs(admin(['timezone' => 'UTC']));
    $today = CarbonImmutable::now('UTC');
    Post::factory()->forAccount(SocialAccount::factory()->create(['platform' => Platform::X]))->published()->create(['published_at' => $today->subDays(3), 'publication_updated_at' => $today->subDays(3)]);
    $page = visit(route('admin.posts.index', ['range' => 'custom', 'start' => $today->subDays($days - 1)->toDateString(), 'end' => $today->toDateString()]))->resize($width, 844);

    expect(expectReadableDates($page, '@admin-publishing-chart')->count())->toBeGreaterThanOrEqual(3);
    $page->assertNoJavaScriptErrors();
})->with(['days' => 30, 'weeks' => 120, 'months' => 300])->with(['phone' => 390, 'desktop' => 1280]);

test('the publishing chart names the whole week in its tooltip', function (): void {
    $this->actingAs(admin(['timezone' => 'UTC']));
    $today = CarbonImmutable::now('UTC');
    $channel = SocialAccount::factory()->create(['platform' => Platform::X]);

    foreach (range(1, 118, 7) as $daysAgo) {
        Post::factory()->forAccount($channel)->published()->create(['published_at' => $today->subDays($daysAgo), 'publication_updated_at' => $today->subDays($daysAgo)]);
    }

    $page = visit(route('admin.posts.index', ['range' => 'custom', 'start' => $today->subDays(119)->toDateString(), 'end' => $today->toDateString()]));
    waitFor($page, '@admin-chart-bar');
    $page->hover('[data-testid="admin-chart-bar"] >> nth=2');
    waitFor($page, '@analytics-chart-tooltip');

    expect($page->text('@analytics-chart-tooltip'))->toMatch('/\d+ [A-Z][a-z]{2} – \d+ [A-Z][a-z]{2}/');
});

test('a daily chart of the networks page keeps its dates readable on a phone', function (): void {
    $this->actingAs(admin(['timezone' => 'UTC']));
    SocialAccount::factory()->create(['platform' => Platform::X]);
    $page = visit(route('admin.networks.index'))->resize(390, 844);

    expect(expectReadableDates($page, '@admin-networks-total')->count())->toBeGreaterThanOrEqual(4);
    $page->assertNoJavaScriptErrors();
});

test('the networks table sorts by the column clicked and flips on a second click', function (): void {
    $this->actingAs(admin());
    SocialAccount::factory()->count(2)->create(['platform' => Platform::X]);
    SocialAccount::factory()->create(['platform' => Platform::LinkedIn]);

    $page = visit(route('admin.networks.index'));

    waitForState($page, '@admin-networks-table th:has(@admin-networks-table-sort-connected)', "element.getAttribute('aria-sort') === 'descending'");

    $page->click('@admin-networks-table-sort-label');
    waitForState($page, '@admin-networks-table th:has(@admin-networks-table-sort-label)', "element.getAttribute('aria-sort') !== 'none'");
    $first = elementsMap($page, '@admin-networks-table th:has(@admin-networks-table-sort-label)', "element.getAttribute('aria-sort')")[0];

    $page->click('@admin-networks-table-sort-label');
    waitForState($page, '@admin-networks-table th:has(@admin-networks-table-sort-label)', "element.getAttribute('aria-sort') !== ".json_encode($first));
    $page->assertNoJavaScriptErrors();
});

test('switching the networks tab keeps the period in the address', function (): void {
    $this->actingAs(admin());

    $page = visit(route('admin.networks.index', ['range' => '7d']));
    waitFor($page, '@admin-networks-tab-permissions');
    $page->click('@admin-networks-tab-permissions');

    waitForCondition($page, "location.search.includes('tab=permissions')");
    expect($page->script('location.search'))->toContain('range=7d');
    $page->assertNoJavaScriptErrors();
});

test('picking a network narrows the publishing numbers and keeps the period', function (): void {
    $this->actingAs(admin());
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::X]), now()->subHour());
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedIn]), now()->subHour());

    $page = visit(route('admin.posts.index', ['range' => '7d']));
    waitFor($page, '@admin-stat-published-value');
    $page->assertSeeIn('@admin-stat-published-value', '2');

    $page->click('@admin-posts-network-filter');
    waitFor($page, '@admin-posts-network-option-x');
    $page->click('@admin-posts-network-option-x');

    waitForCondition($page, "location.search.includes('networks')");
    waitForText($page, '@admin-stat-published-value', '1');
    expect($page->script('location.search'))->toContain('range=7d');
    $page->assertNoJavaScriptErrors();
});

test('the custom range calendar opens from the presets\' side of the page', function (): void {
    $this->actingAs(admin());

    $page = visit(route('admin.posts.index'))->resize(1440, 900);
    waitFor($page, '@insights-range-custom');
    $page->click('@insights-range-custom');
    waitFor($page, '[data-slot="popover-content"]');

    $alignment = $page->script(<<<'JS'
        (() => {
            const presets = document.querySelector('[data-testid="insights-range-presets-group"]').getBoundingClientRect();
            const calendar = document.querySelector('[data-slot="popover-content"]').getBoundingClientRect();
            const onTheRight = presets.left + presets.width / 2 > window.innerWidth / 2;

            return { offset: onTheRight ? Math.abs(calendar.right - presets.right) : Math.abs(calendar.left - presets.left) };
        })()
    JS);

    expect($alignment['offset'])->toBeLessThanOrEqual(2);
    $page->assertNoJavaScriptErrors();
});
