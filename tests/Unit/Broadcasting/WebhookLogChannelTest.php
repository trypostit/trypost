<?php

declare(strict_types=1);

use App\Broadcasting\WebhookLogChannel;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;

test('webhook log channel allows the account owner', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $user->update(['current_workspace_id' => $workspace->id]);
    $user->refresh();

    $webhook = Webhook::factory()->create(['workspace_id' => $workspace->id]);

    expect((new WebhookLogChannel)->join($user, $webhook))->toBeTrue();
});

test('webhook log channel allows a workspace admin', function (): void {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id]);
    $admin = User::factory()->create(['account_id' => $owner->account_id]);
    $workspace->members()->attach($admin->id, membershipPivot('admin'));
    $admin->update(['current_workspace_id' => $workspace->id]);
    $admin->refresh();

    $webhook = Webhook::factory()->create(['workspace_id' => $workspace->id]);

    expect((new WebhookLogChannel)->join($admin, $webhook))->toBeTrue();
});

test('webhook log channel denies a member', function (): void {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id]);
    $member = User::factory()->create(['account_id' => $owner->account_id]);
    $workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $workspace->id]);
    $member->refresh();

    $webhook = Webhook::factory()->create(['workspace_id' => $workspace->id]);

    expect((new WebhookLogChannel)->join($member, $webhook))->toBeFalse();
});

test('webhook log channel denies a member who needs approval', function (): void {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id]);
    $requester = User::factory()->create(['account_id' => $owner->account_id]);
    $workspace->members()->attach($requester->id, membershipPivot('approval'));
    $requester->update(['current_workspace_id' => $workspace->id]);
    $requester->refresh();

    $webhook = Webhook::factory()->create(['workspace_id' => $workspace->id]);

    expect((new WebhookLogChannel)->join($requester, $webhook))->toBeFalse();
});

test('webhook log channel denies a user from another workspace', function (): void {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id]);
    $webhook = Webhook::factory()->create(['workspace_id' => $workspace->id]);

    $outsider = User::factory()->create();
    $otherWorkspace = Workspace::factory()->create(['user_id' => $outsider->id]);
    $outsider->update(['current_workspace_id' => $otherWorkspace->id]);
    $outsider->refresh();

    expect((new WebhookLogChannel)->join($outsider, $webhook))->toBeFalse();
});
