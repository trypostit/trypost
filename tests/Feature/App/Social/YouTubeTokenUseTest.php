<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\RefreshSocialToken;
use App\Jobs\VerifyUpcomingPostConnections;
use App\Jobs\VerifyWorkspaceConnections;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Social\ConnectionVerifier;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);
    Queue::fake([RefreshSocialToken::class]);
});

function channelExpiringSoon(Workspace $workspace, Platform $platform): SocialAccount
{
    return SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => $platform,
        'status' => Status::Connected,
        'token_expires_at' => now()->addMinutes(15),
    ]);
}

function workspaceWithAppAccess(): Workspace
{
    $workspace = Workspace::factory()->create();
    subscribeAccount($workspace->account);

    return $workspace;
}

test('the token refresh skips a youtube channel whose account has no app access', function (): void {
    $youtube = channelExpiringSoon(Workspace::factory()->create(), Platform::YouTube);

    $this->artisan('social:refresh-expiring-tokens')->assertSuccessful();

    Queue::assertNotPushed(RefreshSocialToken::class, fn (RefreshSocialToken $job): bool => $job->account->is($youtube));
});

test('the token refresh skips a youtube channel whose account subscription is unpaid', function (): void {
    $workspace = Workspace::factory()->create();
    subscribeAccount($workspace->account, ['stripe_status' => 'unpaid']);
    $youtube = channelExpiringSoon($workspace, Platform::YouTube);

    $this->artisan('social:refresh-expiring-tokens')->assertSuccessful();

    Queue::assertNotPushed(RefreshSocialToken::class, fn (RefreshSocialToken $job): bool => $job->account->is($youtube));
});

test('the token refresh still refreshes a youtube channel of an account with app access', function (): void {
    $youtube = channelExpiringSoon(workspaceWithAppAccess(), Platform::YouTube);

    $this->artisan('social:refresh-expiring-tokens')->assertSuccessful();

    Queue::assertPushed(RefreshSocialToken::class, fn (RefreshSocialToken $job): bool => $job->account->is($youtube));
});

test('the token refresh still refreshes another network of an account without app access', function (): void {
    $linkedin = channelExpiringSoon(Workspace::factory()->create(), Platform::LinkedIn);

    $this->artisan('social:refresh-expiring-tokens')->assertSuccessful();

    Queue::assertPushed(RefreshSocialToken::class, fn (RefreshSocialToken $job): bool => $job->account->is($linkedin));
});

test('a self-hosted install refreshes every youtube channel', function (): void {
    config(['trypost.self_hosted' => true]);
    $youtube = channelExpiringSoon(Workspace::factory()->create(), Platform::YouTube);

    $this->artisan('social:refresh-expiring-tokens')->assertSuccessful();

    Queue::assertPushed(RefreshSocialToken::class, fn (RefreshSocialToken $job): bool => $job->account->is($youtube));
});

test('the daily connection check leaves a youtube channel alone when its account has no app access', function (bool $hasAppAccess): void {
    $workspace = $hasAppAccess ? workspaceWithAppAccess() : Workspace::factory()->create();
    $youtube = channelExpiringSoon($workspace, Platform::YouTube);
    $verifier = Mockery::mock(ConnectionVerifier::class);

    if ($hasAppAccess) {
        $verifier->shouldReceive('verify')->once()->withArgs(fn (SocialAccount $account): bool => $account->is($youtube));
    } else {
        $verifier->shouldNotReceive('verify');
    }

    (new VerifyWorkspaceConnections($workspace))->handle($verifier);
})->with(['without app access' => false, 'with app access' => true]);

test('the upcoming post check leaves a youtube channel alone when its account has no app access', function (bool $hasAppAccess): void {
    $workspace = $hasAppAccess ? workspaceWithAppAccess() : Workspace::factory()->create();
    $youtube = channelExpiringSoon($workspace, Platform::YouTube);
    Post::factory()->forAccount($youtube)->scheduled()->create(['scheduled_at' => now()->addMinutes(20)]);
    $verifier = Mockery::mock(ConnectionVerifier::class);

    if ($hasAppAccess) {
        $verifier->shouldReceive('verify')->once()->withArgs(fn (SocialAccount $account): bool => $account->is($youtube));
    } else {
        $verifier->shouldNotReceive('verify');
    }

    app()->instance(ConnectionVerifier::class, $verifier);
    VerifyUpcomingPostConnections::dispatchSync($workspace->id);
})->with(['without app access' => false, 'with app access' => true]);
