<?php

declare(strict_types=1);

use App\Events\PostDeleted;
use App\Jobs\PostHog\SyncAccountUsage;
use App\Listeners\PostHog\SyncUsageOnPostDeleted;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['services.posthog.enabled' => true, 'services.posthog.api_key' => 'phc_test_key']);

    $this->account = Account::factory()->create();
    $this->user = User::factory()->create(['account_id' => $this->account->id]);
    $this->account->update(['owner_id' => $this->user->id]);
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->user->id,
    ]);
});

test('listener dispatches SyncAccountUsage with the account and workspace ids', function (): void {
    Bus::fake();

    (new SyncUsageOnPostDeleted)->handle(new PostDeleted(
        postId: (string) Str::uuid(),
        workspaceId: (string) $this->workspace->id,
    ));

    Bus::assertDispatched(SyncAccountUsage::class, function ($job) {
        return $job->accountId === (string) $this->account->id
            && $job->workspaceId === (string) $this->workspace->id;
    });
});

test('listener is wired to the PostDeleted event via auto-discovery', function (): void {
    Bus::fake();

    PostDeleted::dispatch((string) Str::uuid(), (string) $this->workspace->id);

    Bus::assertDispatched(SyncAccountUsage::class);
});

test('listener does not dispatch when workspace no longer exists', function (): void {
    Bus::fake();

    (new SyncUsageOnPostDeleted)->handle(new PostDeleted(
        postId: (string) Str::uuid(),
        workspaceId: (string) Str::uuid(),
    ));

    Bus::assertNotDispatched(SyncAccountUsage::class);
});

test('listener does not dispatch when PostHog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);

    Bus::fake();

    (new SyncUsageOnPostDeleted)->handle(new PostDeleted(
        postId: (string) Str::uuid(),
        workspaceId: (string) $this->workspace->id,
    ));

    Bus::assertNotDispatched(SyncAccountUsage::class);
});
