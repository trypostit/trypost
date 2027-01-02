<?php

declare(strict_types=1);

use App\Support\Admin\Impersonation;

test('an admin page is encrypted in the browser history', function (): void {
    $this->actingAs(admin())
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertViewHas('page', fn (array $page): bool => $page['encryptHistory'] === true);
});

test('the app seen as someone else is encrypted in the browser history', function (): void {
    $this->actingAs(workspaceOwner())
        ->withSession([Impersonation::SESSION_KEY => admin()->id])
        ->get(route('app.profile.edit'))
        ->assertOk()
        ->assertViewHas('page', fn (array $page): bool => $page['encryptHistory'] === true);
});

test('a customer using the app keeps the default history', function (): void {
    $this->actingAs(workspaceOwner())
        ->get(route('app.profile.edit'))
        ->assertOk()
        ->assertViewHas('page', fn (array $page): bool => data_get($page, 'encryptHistory', false) === false);
});
