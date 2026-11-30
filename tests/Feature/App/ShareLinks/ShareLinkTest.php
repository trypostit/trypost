<?php

declare(strict_types=1);

use App\Actions\ShareLink\CreateShareLink;
use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Status;
use App\Enums\SocialAccount\Platform;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->user->account_id,
        'user_id' => $this->user->id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

it('creates a link with an 8 character token, a hash and a one hour default', function () {
    $this->freezeSecond();

    $link = CreateShareLink::execute($this->workspace, $this->user, Source::Web, []);

    expect($link->token)->toMatch('/^[A-Za-z0-9]{8}$/')
        ->and($link->token_hash)->toBe(hash_hmac('sha256', $link->token, config('app.key')))
        ->and($link->expires_at->equalTo(now()->addHour()))->toBeTrue()
        ->and($link->url())->toBe(route('share.show', $link->token))
        ->and(ShareLink::findByToken($link->token)?->is($link))->toBeTrue()
        ->and(ShareLink::findByToken('unknown1'))->toBeNull();
});

it('keeps the label, the chosen lifetime and the allowed networks', function () {
    $this->freezeSecond();

    $link = CreateShareLink::execute($this->workspace, $this->user, Source::Api, [
        'label' => 'Padaria do João',
        'expires_in' => 604800,
        'platforms' => ['youtube'],
    ]);

    expect($link->label)->toBe('Padaria do João')
        ->and($link->source)->toBe(Source::Api)
        ->and($link->expires_at->equalTo(now()->addWeek()))->toBeTrue()
        ->and($link->settings)->toEqual(['platforms' => ['youtube']]);
});

it('derives the status from its dates', function () {
    $link = ShareLink::factory()->create(['expires_at' => now()->addHour()]);

    expect($link->status())->toBe(Status::Active);

    $this->travelTo($link->expires_at);
    expect($link->status())->toBe(Status::Expired);

    $link->forceFill(['revoked_at' => now()])->save();
    expect($link->status())->toBe(Status::Revoked);
});

it('revokes only an active link', function () {
    $this->freezeSecond();
    $link = ShareLink::factory()->create();

    RevokeShareLink::execute($link);
    $revokedAt = $link->fresh()->revoked_at;

    $this->travel(5)->minutes();
    RevokeShareLink::execute($link->fresh());

    $expired = ShareLink::factory()->create(['expires_at' => now()->subMinute()]);
    RevokeShareLink::execute($expired);

    expect($link->fresh()->revoked_at->equalTo($revokedAt))->toBeTrue()
        ->and($expired->fresh()->revoked_at)->toBeNull()
        ->and($expired->fresh()->status())->toBe(Status::Expired);
});

it('is unusable once its creator can no longer manage channels', function () {
    $admin = workspaceMember($this->workspace, 'admin');
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $admin->id]);

    expect($link->isUsable())->toBeTrue();

    $this->workspace->members()->updateExistingPivot($admin->id, ['is_admin' => false]);
    expect($link->fresh()->isUsable())->toBeFalse();

    $owned = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id]);
    $this->user->delete();
    expect($owned->fresh()->isUsable())->toBeFalse();
});

it('is unusable while the workspace has no app access', function () {
    config(['trypost.self_hosted' => false]);
    $link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->user->id]);

    expect($link->isUsable())->toBeFalse();

    config(['trypost.self_hosted' => true]);
    expect($link->isUsable())->toBeTrue();
});

it('limits networks to the ones it allows', function () {
    $instagramOnly = ShareLink::factory()->create(['settings' => ['platforms' => ['instagram']]]);
    $everything = ShareLink::factory()->create();

    expect($instagramOnly->allowsPlatform(Platform::Instagram))->toBeTrue()
        ->and($instagramOnly->allowsPlatform(Platform::InstagramFacebook))->toBeTrue()
        ->and($instagramOnly->allowsPlatform(Platform::X))->toBeFalse()
        ->and($everything->allowsPlatform(Platform::X))->toBeTrue();
});

it('keeps channels connected through a link when the link is deleted', function () {
    $link = ShareLink::factory()->for($this->workspace)->create();
    $account = SocialAccount::factory()->for($this->workspace)->create();
    $account->forceFill(['share_link_id' => $link->id])->save();

    expect($link->socialAccounts()->pluck('id')->all())->toBe([$account->id]);

    $link->delete();

    expect($account->fresh()->share_link_id)->toBeNull();
});

it('deletes a workspace that has links and channels connected through them', function () {
    $link = ShareLink::factory()->for($this->workspace)->create();
    $account = SocialAccount::factory()->for($this->workspace)->create();
    $account->forceFill(['share_link_id' => $link->id])->save();

    Workspace::query()->whereKey($this->workspace->id)->delete();

    expect(ShareLink::query()->count())->toBe(0)
        ->and(SocialAccount::query()->whereKey($account->id)->exists())->toBeFalse();
});
