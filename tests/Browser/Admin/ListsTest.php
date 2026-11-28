<?php

declare(strict_types=1);

use App\Models\User;
use Stripe\ApiRequestor;

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

test('the users search narrows the list by name or email', function () {
    $admin = admin(['name' => 'Admin']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $this->actingAs($admin);

    $page = visit(route('admin.users.index'));

    waitFor($page, "@admin-user-{$ada->id}");
    $page->fill('@header-search-input', 'grace');
    waitForCondition($page, "location.search.includes('search=grace')");
    waitForGone($page, "@admin-user-{$ada->id}");
    waitFor($page, "@admin-user-{$grace->id}");
    $page->assertNoJavaScriptErrors();
});
