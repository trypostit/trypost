<?php

declare(strict_types=1);

use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\SocialAccount\Platform;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->admin->account_id,
        'user_id' => $this->admin->id,
        'name' => 'Agency Workspace',
    ]);
    $this->workspace->members()->attach($this->admin->id, membershipPivot('admin'));
    $this->admin->update(['current_workspace_id' => $this->workspace->id]);
    $this->link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);
});

it('does not start anything on open', function () {
    $this->get(route('share.show', $this->link->token))->assertOk();
    $this->get(route('share.show', $this->link->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('app/share/ChannelConnection')
            ->where('status', 'active')
            ->where('workspace', 'Agency Workspace')
            ->has('platforms')
            ->where('connected', []));

    expect(PendingConnection::current())->toBeNull()
        ->and(SocialAccount::query()->count())->toBe(0);
});

it('answers an unknown token with not found', function () {
    $this->get(route('share.show', 'unknown1'))->assertNotFound();
});

it('shows the expired, removed and unavailable states', function () {
    $expired = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id, 'expires_at' => now()->subMinute()]);
    $revoked = RevokeShareLink::execute(ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]));
    $orphaned = ShareLink::factory()->for($this->workspace)->create(['created_by' => null]);

    foreach (['expired' => $expired, 'revoked' => $revoked, 'unavailable' => $orphaned] as $status => $link) {
        $this->get(route('share.show', $link->token))
            ->assertGone()
            ->assertInertia(fn ($page) => $page->where('status', $status)->missing('workspace'));
    }
});

it('lists only the channels this browser connected', function () {
    $mine = SocialAccount::factory()->for($this->workspace)->create();
    $mine->forceFill(['share_link_id' => $this->link->id])->save();
    $someoneElse = SocialAccount::factory()->for($this->workspace)->create();
    $someoneElse->forceFill(['share_link_id' => $this->link->id])->save();

    $this->withSession(["share_links.{$this->link->id}.connected" => [$mine->id]])
        ->get(route('share.show', $this->link->token))
        ->assertInertia(fn ($page) => $page->has('connected', 1)->where('connected.0.id', $mine->id));
});

it('starts the network connect from the page', function () {
    $response = $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => 'youtube']));

    expect((string) $response->headers->get('Location'))->toStartWith('https://accounts.google.com/');
    expect(PendingConnection::current()?->shareLink()?->is($this->link))->toBeTrue()
        ->and(PendingConnection::current()->workspaceId())->toBe($this->workspace->id);
});

it('refuses a network the link does not allow', function () {
    $this->link->update(['settings' => ['platforms' => ['youtube']]]);

    $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => 'x']))->assertNotFound();
    $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => 'linkedin-page']))->assertNotFound();
});

it('sends a dead link back to its page instead of starting', function () {
    RevokeShareLink::execute($this->link);

    $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => 'youtube']))
        ->assertRedirect(route('share.show', $this->link->token));

    expect(PendingConnection::current())->toBeNull();
});

it('starts both instagram methods when the link allows instagram', function (string $method) {
    $this->link->update(['settings' => ['platforms' => ['instagram']]]);

    $response = $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => $method]));

    expect($response->isRedirect())->toBeTrue()
        ->and(PendingConnection::current()?->platform()?->value)->toBe($method);
})->with(['instagram', 'instagram-facebook']);

it('connects bluesky from the share form as a guest', function () {
    $this->get(route('share.connect', ['token' => $this->link->token, 'platform' => 'bluesky']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('app/accounts/BlueskyConnect')
            ->where('backUrl', $this->link->url())
            ->where('submitUrl', route('share.connect.store', ['token' => $this->link->token, 'platform' => 'bluesky'])));

    $service = config('trypost.platforms.bluesky.default_service');

    Http::fake([
        "{$service}/xrpc/com.atproto.server.createSession" => Http::response([
            'did' => 'did:plc:client',
            'handle' => 'client.bsky.social',
            'accessJwt' => 'access',
            'refreshJwt' => 'refresh',
            'emailConfirmed' => true,
        ]),
        "{$service}/xrpc/com.atproto.server.getSession" => Http::response(['did' => 'did:plc:client', 'handle' => 'client.bsky.social', 'emailConfirmed' => true]),
        "{$service}/xrpc/app.bsky.actor.getProfile*" => Http::response(['displayName' => 'Client', 'avatar' => null]),
        config('trypost.platforms.bluesky.public_appview').'/xrpc/app.bsky.actor.getProfile*' => Http::response(['displayName' => 'Client', 'avatar' => null]),
    ]);

    $this->post(route('share.connect.store', ['token' => $this->link->token, 'platform' => 'bluesky']), [
        'identifier' => 'client.bsky.social',
        'password' => 'app-password',
    ])->assertRedirect(route('app.social.connect.show', Platform::Bluesky));

    finishSocialConnect(Platform::Bluesky)->assertRedirect(route('share.show', $this->link->token));

    expect(SocialAccount::query()->sole()->share_link_id)->toBe($this->link->id);
});

it('isolates the page from tracking and caching', function () {
    $response = $this->get(route('share.show', $this->link->token));

    $response->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn ($page) => $page->where('tracking', false)->where('auth.user', null));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->not->toContain('googletagmanager.com');
});
