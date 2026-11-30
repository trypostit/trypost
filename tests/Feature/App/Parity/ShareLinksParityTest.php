<?php

declare(strict_types=1);

use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Status;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\ShareLink\CreateShareLinkTool;
use App\Mcp\Tools\ShareLink\GetShareLinkTool;
use App\Mcp\Tools\ShareLink\RevokeShareLinkTool;
use App\Models\ShareLink;

beforeEach(function () {
    ['user' => $this->user, 'workspace' => $this->workspace, 'token' => $this->token] = parityContext();
});

test('a link created through the web, the api and mcp is stored the same way', function () {
    $this->freezeSecond();

    $this->actingAs($this->user)->postJson(route('app.share-links.store'), ['expires_in' => 86400])->assertCreated();
    auth()->forgetGuards();
    $api = $this->withHeaders(parityApi($this->token))
        ->postJson(route('api.share-links.store'), ['type' => 'channel_connection', 'expires_in' => 86400])
        ->assertCreated();
    TryPostServer::actingAs($this->user)->tool(CreateShareLinkTool::class, ['type' => 'channel_connection', 'expires_in' => 86400])->assertOk();

    $links = ShareLink::query()->where('workspace_id', $this->workspace->id)->get();

    expect($links)->toHaveCount(3)
        ->and($links->pluck('source')->all())->toEqualCanonicalizing([Source::Web, Source::Api, Source::Mcp])
        ->and($links->every(fn (ShareLink $link): bool => $link->expires_at->equalTo(now()->addDay())))->toBeTrue()
        ->and($api->json('url'))->toBe($links->firstWhere('source', Source::Api)->url());
});

test('the web, the api and mcp refuse the same lifetime', function () {
    $this->actingAs($this->user)->postJson(route('app.share-links.store'), ['expires_in' => 60])->assertUnprocessable();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.share-links.store'), ['type' => 'channel_connection', 'expires_in' => 60])->assertUnprocessable();
    TryPostServer::actingAs($this->user)->tool(CreateShareLinkTool::class, ['type' => 'channel_connection', 'expires_in' => 60])->assertHasErrors();

    expect(ShareLink::query()->count())->toBe(0);
});

test('the api and mcp refuse the same networks and missing type', function () {
    foreach ([['type' => 'channel_connection', 'platforms' => ['linkedin-page']], ['type' => 'channel_connection', 'platforms' => ['myspace']], ['platforms' => ['youtube']]] as $payload) {
        auth()->forgetGuards();
        $this->withHeaders(parityApi($this->token))->postJson(route('api.share-links.store'), $payload)->assertUnprocessable();
        TryPostServer::actingAs($this->user)->tool(CreateShareLinkTool::class, $payload)->assertHasErrors();
    }

    expect(ShareLink::query()->count())->toBe(0);
});

test('a link created on one surface is revoked on another', function () {
    $first = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id, 'source' => Source::Web]);
    $second = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id, 'source' => Source::Mcp]);
    $third = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id, 'source' => Source::Api]);

    TryPostServer::actingAs($this->user)->tool(RevokeShareLinkTool::class, ['share_link_id' => $first->id])->assertOk();
    $this->withHeaders(parityApi($this->token))->deleteJson(route('api.share-links.destroy', $second))->assertOk()->assertJson(['status' => 'revoked']);
    auth()->forgetGuards();
    $this->actingAs($this->user)->delete(route('app.share-links.destroy', $third))->assertRedirect();

    expect(collect([$first, $second, $third])->map(fn (ShareLink $link): Status => $link->fresh()->status())->unique()->all())->toBe([Status::Revoked]);

    $this->get(route('share.show', $first->token))->assertGone();
});

test('the api and mcp report the same link', function () {
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id, 'label' => 'Bakery']);

    $api = $this->withHeaders(parityApi($this->token))->getJson(route('api.share-links.show', $link))->assertOk()->json();
    $mcp = TryPostServer::actingAs($this->user)->tool(GetShareLinkTool::class, ['share_link_id' => $link->id]);

    $mcp->assertOk()->assertStructuredContent($api);
});
