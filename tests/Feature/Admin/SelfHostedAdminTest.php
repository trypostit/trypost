<?php

declare(strict_types=1);

use App\Http\Resources\App\HandleInertiaRequests\AuthUserResource;

beforeEach(function () {
    $this->admin = admin();
});

test('a self-hosted install has no admin: every page answers 404, even to an admin', function () {
    config()->set('trypost.self_hosted', true);
    $this->actingAs($this->admin);

    $this->get(route('admin.dashboard'))->assertNotFound();
    $this->get(route('admin.users.index'))->assertNotFound();
    $this->get(route('admin.users.show', $this->admin))->assertNotFound();
    $this->get(route('admin.networks.index'))->assertNotFound();
});

test('a self-hosted install answers 404 to a guest too, never the login', function () {
    config()->set('trypost.self_hosted', true);

    $this->get(route('admin.users.index'))->assertNotFound();
});

test('a self-hosted install never offers the admin in the app menu', function (bool $selfHosted) {
    config()->set('trypost.self_hosted', $selfHosted);

    expect(AuthUserResource::make($this->admin)['can_access_admin'])->toBe(! $selfHosted);
})->with([
    'self-hosted' => [true],
    'TryPost Cloud' => [false],
]);
