<?php

declare(strict_types=1);

use App\Enums\Integration\Integration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->user->account_id,
        'user_id' => $this->user->id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->user->refresh();
    subscribeAccount($this->user->account);
});

it('lists every integration on Cloud, in order', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.integrations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('app/settings/workspace/integrations/Index')
            ->where('integrations', ['chatgpt', 'claude', 'n8n', 'zapier', 'mcp']));
});

it('leaves Zapier out on a self-hosted install', function (): void {
    config(['trypost.self_hosted' => true]);

    $this->actingAs($this->user)
        ->get(route('app.integrations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('integrations', ['chatgpt', 'claude', 'n8n', 'mcp']));

    $this->get(route('app.integrations.show', Integration::Zapier))->assertNotFound();
});

it('shows each integration', function (Integration $integration): void {
    $this->actingAs($this->user)
        ->get(route('app.integrations.show', $integration))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('app/settings/workspace/integrations/Show')
            ->where('integration', $integration->value)
            ->where('mcpUrl', route('mcp.trypost')));
})->with(Integration::cases());

it('answers an unknown integration with a 404', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.integrations.show', 'nope'))
        ->assertNotFound();
});

it('opens both pages for every workspace member', function (string $access): void {
    $member = User::factory()->create(['account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot($access));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($member->fresh())->get(route('app.integrations.index'))->assertOk();
    $this->get(route('app.integrations.show', Integration::N8n))->assertOk();
})->with(['member', 'approval']);

it('forbids users without workspace access', function (): void {
    $outsider = User::factory()->create();
    subscribeAccount($outsider->account);
    $outsider->update(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($outsider->fresh())->get(route('app.integrations.index'))->assertForbidden();
    $this->get(route('app.integrations.show', Integration::Claude))->assertForbidden();
});

it('has no connection state for the integrations that use an API key', function (Integration $integration): void {
    $this->actingAs($this->user)
        ->get(route('app.integrations.show', $integration))
        ->assertInertia(fn ($page) => $page->where('connected', null));
})->with([Integration::N8n, Integration::Zapier]);

it('follows only its own app', function (string $clientName, Integration $connected): void {
    mcpAccessToken($this->user, mcpOauthClient($clientName), $this->workspace);
    $this->actingAs($this->user);

    foreach ([Integration::ChatGpt, Integration::Claude, Integration::Mcp] as $integration) {
        $this->get(route('app.integrations.show', $integration))
            ->assertInertia(fn ($page) => $page->where('connected', $integration === $connected));
    }
})->with([
    'Claude Code' => ['Claude Code', Integration::Claude],
    'ChatGPT' => ['ChatGPT', Integration::ChatGpt],
    'Cursor' => ['Cursor', Integration::Mcp],
]);

it('stops inviting the user to connect an AI as soon as one connects', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.integrations.show', Integration::Claude))
        ->assertInertia(fn ($page) => $page->whereNot('mcpPrompt', null));

    mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);
    $this->get(route('app.integrations.show', Integration::Claude));

    $this->get(route('app.integrations.index'))
        ->assertInertia(fn ($page) => $page->where('mcpPrompt', null));
});

it('does not count a connection to another workspace', function (): void {
    $other = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $other->members()->attach($this->user->id, membershipPivot('admin'));
    mcpAccessToken($this->user, mcpOauthClient('Claude'), $other);

    $this->actingAs($this->user)
        ->get(route('app.integrations.show', Integration::Claude))
        ->assertInertia(fn ($page) => $page->where('connected', false));
});

it('does not count a teammate connection', function (): void {
    $member = User::factory()->create(['account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot('member'));
    mcpAccessToken($member, mcpOauthClient('Claude'), $this->workspace);

    $this->actingAs($this->user)
        ->get(route('app.integrations.show', Integration::Claude))
        ->assertInertia(fn ($page) => $page->where('connected', false));
});

it('does not count an expired connection', function (): void {
    $token = mcpAccessToken($this->user, mcpOauthClient('Claude'), $this->workspace);
    $token->forceFill(['expires_at' => now()->subMinute()])->saveQuietly();
    DB::table('oauth_refresh_tokens')->insert([
        'id' => Str::random(80),
        'access_token_id' => $token->id,
        'revoked' => false,
        'expires_at' => now()->subMinute(),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.integrations.show', Integration::Claude))
        ->assertInertia(fn ($page) => $page->where('connected', false));
});

it('gives the address of this install without a trailing slash', function (): void {
    config(['app.url' => 'https://social.example.com/']);

    $this->actingAs($this->user)
        ->get(route('app.integrations.show', Integration::N8n))
        ->assertInertia(fn ($page) => $page->where('baseUrl', 'https://social.example.com'));
});
