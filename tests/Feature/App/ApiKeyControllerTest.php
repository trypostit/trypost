<?php

declare(strict_types=1);

use App\Enums\PostHog\ApiKeyEvent;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\AccessToken;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\PassportSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Support\SessionKey;
use Laravel\Passport\ClientRepository;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->user->account_id,
        'user_id' => $this->user->id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->user->refresh();
});

function makeWorkspaceToken(User $user, Workspace $workspace): AccessToken
{
    $result = $user->createToken('Existing');
    $token = AccessToken::find($result->token->id);
    $token->forceFill(['workspace_id' => $workspace->id])->saveQuietly();

    return $token->refresh();
}

it('shows api keys page', function (): void {
    makeWorkspaceToken($this->user, $this->workspace);

    $this->actingAs($this->user)
        ->get(route('app.api-keys.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('app/settings/workspace/ApiKeys')
            ->has('apiTokens', 1)
        );
});

it('excludes workspace-bound mcp oauth grants from the api keys page', function (): void {
    makeWorkspaceToken($this->user, $this->workspace);
    $oauth = mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);

    $this->actingAs($this->user)
        ->get(route('app.api-keys.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('apiTokens', 1)
            ->where('apiTokens', fn ($tokens): bool => collect($tokens)->every(
                fn (array $token): bool => $token['id'] !== $oauth->id,
            )));
});

it('cannot delete a workspace-bound mcp oauth grant through api keys', function (): void {
    $oauth = mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);

    $this->actingAs($this->user)
        ->delete(route('app.api-keys.destroy', $oauth->id))
        ->assertNotFound();

    expect($oauth->fresh()->revoked)->toBeFalse();
});

it('creates an api key', function (): void {
    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), ['name' => 'My API Key'])
        ->assertRedirect()
        ->assertInertiaFlash('plainToken')
        ->assertSessionMissing('flash.success');

    $tokens = AccessToken::where('user_id', $this->user->id)
        ->where('workspace_id', $this->workspace->id)
        ->get();

    expect($tokens)->toHaveCount(1);
    expect($tokens->first()->name)->toBe('My API Key');
    expect($tokens->first()->revoked)->toBeFalse();
    expect($tokens->first()->expires_at)->toBeNull();
});

it('hands over a key that works', function (): void {
    $this->actingAs($this->user)->post(route('app.api-keys.store'), ['name' => 'My API Key']);

    $this->withToken(data_get(session(SessionKey::FLASH_DATA), 'plainToken'))
        ->getJson(route('api.posts.index'))
        ->assertOk();
});

it('hands over a key that works when it is regenerated', function (): void {
    $token = makeWorkspaceToken($this->user, $this->workspace);
    $this->actingAs($this->user)->post(route('app.api-keys.regenerate', $token->id));

    $this->withToken(data_get(session(SessionKey::FLASH_DATA), 'plainToken'))
        ->getJson(route('api.posts.index'))
        ->assertOk();
});

it('bootstraps the personal access client idempotently', function (): void {
    DB::table('oauth_clients')
        ->whereJsonContains('grant_types', 'personal_access')
        ->delete();

    $seeder = app(PassportSeeder::class);
    $clients = app(ClientRepository::class);

    $seeder->run($clients);
    $seeder->run($clients);

    expect(DB::table('oauth_clients')
        ->whereJsonContains('grant_types', 'personal_access')
        ->count())->toBe(1);

    expect($this->user->createToken('Self-hosted API Key')->accessToken)->toBeString();
});

it('creates an api key with expiration', function (): void {
    $expiresAt = now()->addDays(30)->startOfDay();

    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), [
            'name' => 'Expiring Key',
            'expires_at' => $expiresAt->format('Y-m-d'),
        ])
        ->assertRedirect();

    $token = AccessToken::where('user_id', $this->user->id)
        ->where('workspace_id', $this->workspace->id)
        ->first();

    expect($token->expires_at)->not->toBeNull()
        ->and($token->expires_at->toDateString())->toBe($expiresAt->toDateString())
        ->and($token->expires_at->format('H:i:s'))->toBe('23:59:59');
});

it('validates name is required', function (): void {
    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), [])
        ->assertSessionHasErrors('name');
});

it('rejects an expiration in the past', function (): void {
    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), [
            'name' => 'Past Key',
            'expires_at' => now()->subDay()->toDateString(),
        ])
        ->assertSessionHasErrors('expires_at');
});

it('allows an expiration of today', function (): void {
    $today = now()->toDateString();

    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), [
            'name' => 'Expires Today',
            'expires_at' => $today,
        ])
        ->assertRedirect();

    $token = AccessToken::where('user_id', $this->user->id)
        ->where('workspace_id', $this->workspace->id)
        ->where('name', 'Expires Today')
        ->firstOrFail();

    expect($token->expires_at->toDateString())->toBe($today)
        ->and($token->expires_at->format('H:i:s'))->toBe('23:59:59');
});

it('revokes an api key', function (): void {
    $token = makeWorkspaceToken($this->user, $this->workspace);

    $this->actingAs($this->user)
        ->delete(route('app.api-keys.destroy', $token->id))
        ->assertRedirect();

    expect($token->refresh()->revoked)->toBeTrue();
});

it('regenerates an api key with the same name and expiry', function (): void {
    $token = makeWorkspaceToken($this->user, $this->workspace);
    $expiresAt = now()->addMonth()->endOfDay();
    $token->forceFill(['expires_at' => $expiresAt])->saveQuietly();

    $response = $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertRedirect()
        ->assertInertiaFlash('plainToken')
        ->assertSessionMissing('flash.success');

    $replacement = AccessToken::where('user_id', $this->user->id)
        ->where('workspace_id', $this->workspace->id)
        ->where('revoked', false)
        ->sole();

    expect($token->refresh()->revoked)->toBeTrue()
        ->and($replacement->id)->not->toBe($token->id)
        ->and($replacement->name)->toBe('Existing')
        ->and($replacement->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());
});

it('regenerating an expired api key issues a key that never expires', function (): void {
    $token = makeWorkspaceToken($this->user, $this->workspace);
    $token->forceFill(['expires_at' => now()->subDay()])->saveQuietly();

    $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertRedirect();

    $replacement = AccessToken::where('user_id', $this->user->id)
        ->where('revoked', false)
        ->sole();

    expect($replacement->expires_at)->toBeNull();
});

it('cannot regenerate a revoked api key', function (): void {
    $token = makeWorkspaceToken($this->user, $this->workspace);
    $token->forceFill(['revoked' => true])->saveQuietly();

    $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertNotFound();
});

it('cannot regenerate an api key from another workspace', function (): void {
    $otherUser = User::factory()->create();
    $otherWorkspace = Workspace::factory()->create([
        'account_id' => $otherUser->account_id,
        'user_id' => $otherUser->id,
    ]);
    $token = makeWorkspaceToken($otherUser, $otherWorkspace);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertNotFound();

    expect($token->refresh()->revoked)->toBeFalse();
});

it('cannot regenerate a workspace-bound mcp oauth grant through api keys', function (): void {
    $oauth = mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $oauth->id))
        ->assertNotFound();

    expect($oauth->fresh()->revoked)->toBeFalse();
});

it('member cannot regenerate api key', function (): void {
    $member = User::factory()->create(['account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $token = makeWorkspaceToken($this->user, $this->workspace);

    $this->actingAs($member)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertForbidden();

    expect($token->refresh()->revoked)->toBeFalse();
});

it('cannot delete api key from another workspace', function (): void {
    $otherUser = User::factory()->create();
    $otherWorkspace = Workspace::factory()->create([
        'account_id' => $otherUser->account_id,
        'user_id' => $otherUser->id,
    ]);
    $token = makeWorkspaceToken($otherUser, $otherWorkspace);

    $this->actingAs($this->user)
        ->delete(route('app.api-keys.destroy', $token->id))
        ->assertNotFound();
});

it('member cannot create api key', function (): void {
    $member = User::factory()->create(['account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($member)
        ->post(route('app.api-keys.store'), ['name' => 'Test Key'])
        ->assertForbidden();
});

it('member cannot delete api key', function (): void {
    $member = User::factory()->create(['account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $token = makeWorkspaceToken($this->user, $this->workspace);

    $this->actingAs($member)
        ->delete(route('app.api-keys.destroy', $token->id))
        ->assertForbidden();
});

it('api keys page requires authentication', function (): void {
    $this->get(route('app.api-keys.index'))->assertRedirect(route('login'));
});

it('marks each api key as active, expiring soon or expired', function (): void {
    $this->travelTo(now()->startOfDay()->addHours(12));

    $never = makeWorkspaceToken($this->user, $this->workspace);
    $never->forceFill(['expires_at' => null])->saveQuietly();
    $later = makeWorkspaceToken($this->user, $this->workspace);
    $later->forceFill(['expires_at' => now()->addDays(30), 'created_at' => now()->subMinute()])->saveQuietly();
    $soon = makeWorkspaceToken($this->user, $this->workspace);
    $soon->forceFill(['expires_at' => now()->addDays(3), 'created_at' => now()->subMinutes(2)])->saveQuietly();
    $expired = makeWorkspaceToken($this->user, $this->workspace);
    $expired->forceFill(['expires_at' => now()->subDay(), 'created_at' => now()->subMinutes(3)])->saveQuietly();

    $tokens = collect($this->actingAs($this->user)
        ->get(route('app.api-keys.index'))
        ->viewData('page')['props']['apiTokens'])
        ->pluck('status', 'id');

    expect($tokens[$never->id])->toBe('active')
        ->and($tokens[$later->id])->toBe('active')
        ->and($tokens[$soon->id])->toBe('expiring_soon')
        ->and($tokens[$expired->id])->toBe('expired');
});

it('creating an api key tracks api_key.created', function (): void {
    enablePostHog();
    Queue::fake([CaptureAccountEvent::class]);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), ['name' => 'My API Key'])
        ->assertRedirect();

    Queue::assertPushedOn('posthog', CaptureAccountEvent::class, fn (CaptureAccountEvent $job) => $job->event === ApiKeyEvent::Created
        && $job->distinctId === (string) $this->user->id
        && $job->accountId === (string) $this->workspace->account_id
        && $job->properties === ['workspace_id' => (string) $this->workspace->id]);
});

it('regenerating an api key does not track api_key.created', function (): void {
    enablePostHog();
    Queue::fake([CaptureAccountEvent::class]);
    $token = makeWorkspaceToken($this->user, $this->workspace);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.regenerate', $token->id))
        ->assertRedirect();

    Queue::assertNotPushed(CaptureAccountEvent::class);
});

it('creating an api key does not track when posthog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);
    Queue::fake([CaptureAccountEvent::class]);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), ['name' => 'My API Key'])
        ->assertRedirect();

    Queue::assertNotPushed(CaptureAccountEvent::class);
});

it('creating an api key still returns the plain token when tracking it fails', function (): void {
    enablePostHog();
    failDispatchOf(CaptureAccountEvent::class);

    $this->actingAs($this->user)
        ->post(route('app.api-keys.store'), ['name' => 'My API Key'])
        ->assertRedirect()
        ->assertInertiaFlash('plainToken');

    expect(AccessToken::where('user_id', $this->user->id)->where('workspace_id', $this->workspace->id)->where('name', 'My API Key')->exists())->toBeTrue();
});
