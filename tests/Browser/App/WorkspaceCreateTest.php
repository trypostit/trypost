<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;

test('a workspace is created from its name alone', function () {
    config(['trypost.self_hosted' => true]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.workspaces.create'));
    waitFor($page, '@workspaces-create-name');

    $page->fill('@workspaces-create-name', 'Second')
        ->click('@workspaces-create-submit')
        ->assertPathIs(parse_url(route('app.posts.index'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();

    expect(Workspace::where('name', 'Second')->exists())->toBeTrue();
});

test('a legacy subscriber opens new workspace from the menu and creates a second one', function () {
    config(['trypost.self_hosted' => false]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $user->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($user->account);
    connectAiTo($user);
    $this->actingAs($user->fresh());

    $page = visit(route('app.posts.index'));
    waitFor($page, '@sidebar-workspace-menu');
    $page->click('@sidebar-workspace-menu');
    waitFor($page, '@sidebar-workspaces-trigger');
    $page->click('@sidebar-workspaces-trigger');
    waitFor($page, '@sidebar-create-workspace');
    $page->click('@sidebar-create-workspace');
    waitFor($page, '@workspaces-create-name');

    $page->fill('@workspaces-create-name', 'Second')
        ->click('@workspaces-create-submit')
        ->assertPathIs(parse_url(route('app.posts.index'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();

    expect($user->account->workspaces()->count())->toBe(2);
});
