<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Models\User;

test('an admin can open a user profile from the list', function () {
    $admin = admin(['name' => 'Admin']);
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $this->actingAs($admin);

    $page = visit(route('admin.users.index'));

    waitFor($page, "@admin-user-link-{$ada->id}");
    $page->assertMissing('@header-search-input')
        ->click("@admin-user-link-{$ada->id}");

    waitForPath($page, route('admin.users.show', $ada, absolute: false));
    waitFor($page, '@admin-user-overview');
    $page->assertNoJavaScriptErrors();
});

test('the publishing page follows the period picked', function () {
    $this->actingAs(admin());

    $page = visit(route('admin.posts.index'));

    waitFor($page, '@insights-range-7d');
    $page->click('@insights-range-7d');
    waitForCondition($page, "location.search.includes('range=7d')");
    waitFor($page, '@admin-publishing');
    $page->assertNoJavaScriptErrors();
});

test('the networks table sorts by the column clicked and flips on a second click', function () {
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
