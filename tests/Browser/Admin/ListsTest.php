<?php

declare(strict_types=1);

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
