<?php

declare(strict_types=1);

use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Status;
use App\Jobs\ShareLink\SendShareLinkEmail;
use App\Mail\ChannelConnectionInvite;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->admin = User::factory()->create(['locale' => 'pt-BR']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->admin->account_id, 'user_id' => $this->admin->id]);
    $this->workspace->members()->attach($this->admin->id, membershipPivot('admin'));
    $this->admin->update(['current_workspace_id' => $this->workspace->id]);
});

it('creates a link with a label and a lifetime', function () {
    $this->freezeSecond();

    $response = $this->actingAs($this->admin)
        ->postJson(route('app.share-links.store'), ['label' => 'Padaria', 'expires_in' => 86400])
        ->assertCreated();

    $link = ShareLink::query()->sole();

    expect($response->json('url'))->toBe($link->url())
        ->and($response->json('status'))->toBe('active')
        ->and($link->label)->toBe('Padaria')
        ->and($link->source)->toBe(Source::Web)
        ->and($link->created_by)->toBe($this->admin->id)
        ->and($link->expires_at->equalTo(now()->addDay()))->toBeTrue();
});

it('accepts the lifetime the form sends as text', function () {
    $this->freezeSecond();

    $this->actingAs($this->admin)
        ->postJson(route('app.share-links.store'), ['label' => '', 'expires_in' => '604800'])
        ->assertCreated();

    expect(ShareLink::query()->sole()->expires_at->equalTo(now()->addWeek()))->toBeTrue();
});

it('refuses a lifetime outside the options', function () {
    $this->actingAs($this->admin)
        ->postJson(route('app.share-links.store'), ['expires_in' => 60])
        ->assertJsonValidationErrors('expires_in');

    expect(ShareLink::query()->count())->toBe(0);
});

it('refuses members who cannot manage channels', function () {
    $member = workspaceMember($this->workspace);
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);

    $this->actingAs($member)->postJson(route('app.share-links.store'))->assertForbidden();
    $this->actingAs($member)->get(route('app.share-links.index'))->assertForbidden();
    $this->actingAs($member)->delete(route('app.share-links.destroy', $link))->assertForbidden();
    $this->actingAs($member)->postJson(route('app.share-links.email.store', $link), ['email' => 'client@example.com'])->assertForbidden();
});

it('removes a link of the current workspace only', function () {
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);
    $foreign = ShareLink::factory()->create();

    $this->actingAs($this->admin)->delete(route('app.share-links.destroy', $link))->assertRedirect();
    $this->actingAs($this->admin)->delete(route('app.share-links.destroy', $foreign))->assertNotFound();

    expect($link->fresh()->status())->toBe(Status::Revoked)
        ->and($foreign->fresh()->status())->toBe(Status::Active);
});

it('lists links with the channels they connected', function () {
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id, 'label' => 'Padaria']);
    $channel = SocialAccount::factory()->for($this->workspace)->create();
    $channel->forceFill(['share_link_id' => $link->id])->save();
    $revoked = RevokeShareLink::execute(ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]));

    $this->actingAs($this->admin)
        ->get(route('app.share-links.index'))
        ->assertInertia(fn ($page) => $page
            ->component('app/settings/workspace/ShareLinks')
            ->where('hasData', true)
            ->has('shareLinks.data', 2)
            ->where('shareLinks.data.0.id', $revoked->id)
            ->missing('shareLinks.data.0.url')
            ->where('shareLinks.data.1.label', 'Padaria')
            ->where('shareLinks.data.1.url', $link->url())
            ->where('shareLinks.data.1.channels.0.id', $channel->id));
});

it('shows the first-use state without links', function () {
    $this->actingAs($this->admin)
        ->get(route('app.share-links.index'))
        ->assertInertia(fn ($page) => $page->where('hasData', false));
});

it('emails a usable link in the sender language', function () {
    Mail::fake();
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->postJson(route('app.share-links.email.store', $link), ['email' => 'client@example.com'])
        ->assertAccepted();

    Mail::assertSent(ChannelConnectionInvite::class, fn (ChannelConnectionInvite $mail): bool => $mail->hasTo('client@example.com') && $mail->locale === 'pt-BR');
});

it('never emails a link that stopped working', function () {
    Mail::fake();
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->postJson(route('app.share-links.email.store', RevokeShareLink::execute($link)), ['email' => 'client@example.com'])
        ->assertGone();

    Bus::fake();
    $queued = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);
    RevokeShareLink::execute($queued);
    (new SendShareLinkEmail($queued, 'client@example.com'))->handle();

    Mail::assertNothingSent();
});
