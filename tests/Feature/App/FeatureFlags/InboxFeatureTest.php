<?php

declare(strict_types=1);

use App\Features\Inbox;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    Feature::define(Inbox::class);
    config()->set('trypost.self_hosted', false);
    $this->account = Account::factory()->create();
    subscribeAccount($this->account);
});

test('the inbox is disabled on the cloud until it is enabled for the account', function (): void {
    expect($this->account->features()->active(Inbox::class))->toBeFalse()
        ->and(DB::table('feature_flags')->where('name', 'inbox')->where('scope', "account|{$this->account->id}")->value('value'))->toBe('false');

    $this->account->features()->activate(Inbox::class);
    Feature::flushCache();

    expect($this->account->features()->active(Inbox::class))->toBeTrue();
});

test('turning the inbox on in the table reaches the account', function (): void {
    expect($this->account->features()->active(Inbox::class))->toBeFalse();

    DB::table('feature_flags')->where('name', 'inbox')->where('scope', "account|{$this->account->id}")->update(['value' => 'true']);
    Feature::flushCache();

    expect($this->account->features()->active(Inbox::class))->toBeTrue();
});

test('the inbox is enabled for every account on self-hosted, without storing anything', function (): void {
    config()->set('trypost.self_hosted', true);

    expect($this->account->features()->active(Inbox::class))->toBeTrue()
        ->and(DB::table('feature_flags')->count())->toBe(0);
});

test('the inbox is disabled for every account while no network has it, without storing anything', function (): void {
    config()->set('trypost.self_hosted', true);
    setInboxNetworksEnabled(false);

    expect($this->account->features()->active(Inbox::class))->toBeFalse()
        ->and(Feature::active(Inbox::class))->toBeFalse()
        ->and(DB::table('feature_flags')->count())->toBe(0);
});

test('the default scope is the current workspace account', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $this->account->id, 'user_id' => $user->id]);
    $user->update(['current_workspace_id' => $workspace->id]);
    $this->account->features()->activate(Inbox::class);

    $this->actingAs($user);

    expect(Feature::active(Inbox::class))->toBeTrue();
});

test('a check without a signed-in user reads the inbox as on on self-hosted', function (): void {
    config()->set('trypost.self_hosted', true);

    expect(Feature::active(Inbox::class))->toBeTrue();
});

test('a check without a signed-in user reads the inbox as off', function (): void {
    expect(Feature::active(Inbox::class))->toBeFalse();
});

test('an account has the inbox only with the flag on and app access', function (): void {
    expect($this->account->features()->active(Inbox::class))->toBeFalse();

    $this->account->features()->activate(Inbox::class);
    Feature::flushCache();

    expect($this->account->features()->active(Inbox::class))->toBeTrue();

    $this->account->subscriptions()->delete();
    Feature::flushCache();

    expect($this->account->fresh()->features()->active(Inbox::class))->toBeFalse();
});

test('losing app access hides the inbox without touching its stored value, and subscribing again brings it back', function (): void {
    $this->account->features()->activate(Inbox::class);
    $this->account->subscriptions()->delete();
    Feature::flushCache();

    expect($this->account->fresh()->features()->active(Inbox::class))->toBeFalse()
        ->and(DB::table('feature_flags')->where('name', 'inbox')->where('scope', "account|{$this->account->id}")->value('value'))->toBe('true');

    subscribeAccount($this->account);
    Feature::flushCache();

    expect($this->account->fresh()->features()->active(Inbox::class))->toBeTrue();
});

test('an account without app access stores nothing when the inbox is read', function (): void {
    $this->account->subscriptions()->delete();

    expect($this->account->fresh()->features()->active(Inbox::class))->toBeFalse()
        ->and(DB::table('feature_flags')->count())->toBe(0);
});
