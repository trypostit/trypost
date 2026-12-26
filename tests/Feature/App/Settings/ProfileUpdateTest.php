<?php

declare(strict_types=1);

use App\Enums\User\Locale;
use App\Jobs\PostHog\SyncUser;
use App\Models\AccessToken;
use App\Models\Account;
use App\Models\Invite;
use App\Models\Media;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;

test('profile page is displayed', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('app.profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->put(route('app.profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->put(route('app.profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('an email taken in another case is refused', function (): void {
    User::factory()->create(['email' => 'owner@example.com']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('app.profile.update'), ['name' => 'Test User', 'email' => 'Owner@Example.com'])
        ->assertSessionHasErrors('email');

    expect($user->refresh()->email)->not->toBe('Owner@Example.com');
});

test('a new email must be lowercase, as at signup', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('app.profile.update'), ['name' => 'Test User', 'email' => 'New@Example.com'])
        ->assertSessionHasErrors('email');

    $this->put(route('app.profile.update'), ['name' => 'Test User', 'email' => 'new@example.com'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('new@example.com');
});

test('a stored email in another case still saves the profile when it is not changed', function (): void {
    $user = User::factory()->create(['email' => 'Mixed@Example.com']);

    $this->actingAs($user)
        ->put(route('app.profile.update'), ['name' => 'Renamed', 'email' => 'Mixed@Example.com'])
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Renamed')
        ->and($user->email)->toBe('Mixed@Example.com')
        ->and($user->email_verified_at)->not->toBeNull();
});

test('user can switch the UI locale', function (string $locale, Locale $expected): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('app.posts.index'))
        ->put(route('app.profile.language'), [
            'locale' => $locale,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('app.posts.index'))
        ->assertCookieMissing('locale');

    expect($user->refresh()->locale)->toBe($expected);
})->with([
    ['es', Locale::Spanish],
    ['uk', Locale::Ukrainian],
    ['pt-BR', Locale::PortugueseBrazil],
]);

test('the stored locale drives the UI on the next request', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('app.profile.language'), ['locale' => 'ja']);
    $this->actingAs($user)->get(route('app.posts.index'));

    expect(app()->getLocale())->toBe('ja');
});

test('user cannot update locale with invalid code', function (): void {
    $user = User::factory()->create(['locale' => Locale::English]);

    $response = $this
        ->actingAs($user)
        ->put(route('app.profile.language'), [
            'locale' => 'invalid',
        ]);

    $response->assertSessionHasErrors('locale');

    expect($user->refresh()->locale)->toBe(Locale::English);
});

test('user can delete their account', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('app.profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('an owner without app access opens their profile and deletes their account', function (?string $endedStatus): void {
    config()->set('trypost.self_hosted', false);

    $owner = workspaceOwner();
    $workspace = $owner->currentWorkspace;

    if (filled($endedStatus)) {
        subscribeAccount($owner->account, ['stripe_status' => $endedStatus, 'ends_at' => now()->subDay()]);
    }

    $this->actingAs($owner->fresh())
        ->get(route('app.profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('hasAppAccess', false));

    $this->delete(route('app.profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect(User::find($owner->id))->toBeNull()
        ->and(Account::find($owner->account_id))->toBeNull()
        ->and(Workspace::find($workspace->id))->toBeNull();
})->with([
    'never subscribed' => [null],
    'canceled subscription' => ['canceled'],
]);

test('a subscribed owner has app access on their profile', function (): void {
    config()->set('trypost.self_hosted', false);

    $owner = User::factory()->create();
    subscribeAccount($owner->account);

    $this->actingAs($owner->fresh())
        ->get(route('app.profile.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('hasAppAccess', true));
});

test('an owner without a password confirms the deletion with their email', function (): void {
    config()->set('trypost.self_hosted', false);
    $owner = User::factory()->create(['password' => null, 'google_id' => 'google-123']);

    $this->actingAs($owner)
        ->from(route('app.profile.edit'))
        ->delete(route('app.profile.destroy'), ['email_confirmation' => 'other@example.com'])
        ->assertRedirect(route('app.profile.edit'))
        ->assertSessionHasErrors(['email_confirmation' => __('settings.delete_account.email_mismatch')]);
    $this->assertModelExists($owner);

    $this->delete(route('app.profile.destroy'), ['email_confirmation' => $owner->email])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));
    $this->assertModelMissing($owner);
});

test('owner deleting profile revokes their passport tokens', function (): void {
    $owner = User::factory()->create();
    $token = $owner->createToken('API Key')->token;

    $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect(User::find($owner->id))->toBeNull();
    expect(AccessToken::find($token->id)->revoked)->toBeTrue();
});

test('correct password must be provided to delete account', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('app.profile.edit'))
        ->delete(route('app.profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('app.profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('deleting account deletes members who belong to the shared account', function (): void {
    [
        'owner' => $owner,
        'member' => $member,
        'shared_workspaces' => [$workspace],
    ] = strandedMemberOnSharedAccount(
        sharedWorkspaces: 1,
        setMemberCurrent: true,
    );
    $memberToken = $member->createToken('Member API')->token;

    $this
        ->actingAs($owner)
        ->delete(route('app.profile.destroy'), [
            'password' => 'password',
        ]);

    expect(User::find($member->id))->toBeNull();
    expect(AccessToken::find($memberToken->id)->revoked)->toBeTrue();
});

test('user can upload profile photo', function (): void {
    Storage::fake();

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->post(route('app.profile.upload-photo'), [
            'photo' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
        ]);

    $response->assertRedirect();

    $user->refresh();
    expect($user->has_photo)->toBeTrue();
    expect($user->photo_url)->not->toBeNull();
});

test('user cannot upload non-image file as photo', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->post(route('app.profile.upload-photo'), [
            'photo' => UploadedFile::fake()->create('document.pdf', 100),
        ]);

    $response->assertSessionHasErrors('photo');
});

test('user cannot upload a photo over the size limit', function (): void {
    Storage::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('app.profile.upload-photo'), [
            'photo' => UploadedFile::fake()->image('avatar.jpg')->size(2049),
        ])
        ->assertSessionHasErrors('photo');

    expect($user->refresh()->has_photo)->toBeFalse();
});

test('user can delete profile photo', function (): void {
    Storage::fake();

    $user = User::factory()->create();

    // Upload first
    $this->actingAs($user)->post(route('app.profile.upload-photo'), [
        'photo' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
    ]);

    $user->refresh();
    expect($user->has_photo)->toBeTrue();

    // Delete
    $response = $this->actingAs($user)->delete(route('app.profile.delete-photo'));

    $response->assertRedirect();

    $user->refresh();
    expect($user->has_photo)->toBeFalse();
});

test('user cannot upload photo exceeding max size', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->post(route('app.profile.upload-photo'), [
            'photo' => UploadedFile::fake()->image('large.jpg')->size(6000),
        ]);

    $response->assertSessionHasErrors('photo');
});

test('delete account requires authentication', function (): void {
    $response = $this->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    $response->assertRedirect(route('login'));
});

test('member deleting profile does NOT destroy the shared account', function (bool $selfHosted): void {
    config()->set('trypost.self_hosted', $selfHosted);

    $owner = User::factory()->create();
    $member = User::factory()->create(['account_id' => $owner->account_id]);

    $workspace = Workspace::factory()->create([
        'account_id' => $owner->account_id,
        'user_id' => $owner->id,
    ]);
    $owner->workspaces()->attach($workspace->id, membershipPivot('member'));
    $member->workspaces()->attach($workspace->id, membershipPivot('member'));

    $this->actingAs($member)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect($member->fresh())->toBeNull();
    expect(Account::find($owner->account_id))->not->toBeNull();
    expect(Workspace::find($workspace->id))->not->toBeNull();
    expect($owner->fresh())->not->toBeNull();
})->with([true, false]);

test('member deleting profile does not delete shared workspaces they created', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create(['account_id' => $owner->account_id]);

    $sharedWorkspace = Workspace::factory()->create([
        'account_id' => $owner->account_id,
        'user_id' => $member->id,
    ]);
    $sharedWorkspace->members()->attach($owner->id, membershipPivot('admin'));
    $sharedWorkspace->members()->attach($member->id, membershipPivot('member'));

    $this->actingAs($member)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect(User::find($member->id))->toBeNull();
    expect(Workspace::find($sharedWorkspace->id))->not->toBeNull();
    expect(Account::find($owner->account_id))->not->toBeNull();
});

test('member deleting profile detaches them from workspaces', function (bool $selfHosted): void {
    config()->set('trypost.self_hosted', $selfHosted);

    $owner = User::factory()->create();
    $member = User::factory()->create(['account_id' => $owner->account_id]);

    $workspace = Workspace::factory()->create([
        'account_id' => $owner->account_id,
        'user_id' => $owner->id,
    ]);
    $member->workspaces()->attach($workspace->id, membershipPivot('member'));

    $this->actingAs($member)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect($workspace->fresh()->members()->where('users.id', $member->id)->exists())->toBeFalse();
})->with([true, false]);

test('owner deleting profile deletes remaining members of the account', function (): void {
    [
        'owner' => $owner,
        'member' => $member,
        'shared_workspaces' => [$workspace],
    ] = strandedMemberOnSharedAccount(
        sharedWorkspaces: 1,
        setMemberCurrent: true,
    );
    $accountId = $owner->account_id;

    $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect(Account::find($accountId))->toBeNull();
    expect(User::find($member->id))->toBeNull();
});

test('owner deleting profile destroys the account and cascades', function (bool $selfHosted): void {
    config()->set('trypost.self_hosted', $selfHosted);

    $owner = User::factory()->create();
    $accountId = $owner->account_id;

    $workspace = Workspace::factory()->create([
        'account_id' => $accountId,
        'user_id' => $owner->id,
    ]);
    $owner->workspaces()->attach($workspace->id, membershipPivot('member'));

    $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect(Account::find($accountId))->toBeNull();
    expect(Workspace::find($workspace->id))->toBeNull();
})->with([true, false]);

test('owner deleting profile clears media for account workspaces not owned by user_id', function (): void {
    Storage::fake();

    $owner = User::factory()->create();
    $accountId = $owner->account_id;

    $memberCreated = Workspace::factory()->create([
        'account_id' => $accountId,
        'user_id' => User::factory()->create(['account_id' => $accountId])->id,
    ]);
    $media = $memberCreated->addMedia(
        UploadedFile::fake()->image('logo.jpg'),
        'logo',
    );
    $mediaPath = $media->path;
    Storage::assertExists($mediaPath);

    $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect(Account::find($accountId))->toBeNull();
    expect(Workspace::find($memberCreated->id))->toBeNull();
    expect(Media::find($media->id))->toBeNull();
    Storage::assertMissing($mediaPath);
});

test('owner deleting profile clears avatar media', function (): void {
    Storage::fake();

    $owner = User::factory()->create();
    $avatar = $owner->addMedia(
        UploadedFile::fake()->image('avatar.jpg', 200, 200),
        'avatar',
    );
    $avatarPath = $avatar->path;
    Storage::assertExists($avatarPath);

    $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    expect($owner->fresh())->toBeNull();
    expect(Media::find($avatar->id))->toBeNull();
    Storage::assertMissing($avatarPath);
});

test('owner account delete aborts when stripe cancel fails', function (): void {
    Storage::fake();

    $owner = User::factory()->create();
    $account = $owner->account;
    $accountId = $account->id;

    $member = User::factory()->create();
    $member->account?->delete();
    $member->update(['account_id' => $accountId]);

    $workspace = Workspace::factory()->create([
        'account_id' => $accountId,
        'user_id' => $owner->id,
    ]);
    $workspace->members()->attach($owner->id, membershipPivot('member'));
    $workspace->members()->attach($member->id, membershipPivot('member'));

    $media = $workspace->addMedia(
        UploadedFile::fake()->image('logo.jpg'),
        'logo',
    );
    $mediaPath = $media->path;
    Storage::assertExists($mediaPath);

    $invite = Invite::factory()->create([
        'account_id' => $accountId,
        'invited_by' => $owner->id,
        'workspaces' => [$workspace->id],
    ]);

    $account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_test_'.fake()->uuid(),
        'stripe_status' => 'active',
        'stripe_price' => 'price_123',
    ]);

    $mockSubscription = Mockery::mock(Subscription::class);
    $mockSubscription->shouldReceive('ended')->andReturnFalse();
    $mockSubscription->shouldReceive('cancelNow')
        ->once()
        ->andThrow(new RuntimeException('stripe unavailable'));

    $mockAccount = Mockery::mock($account)->makePartial();
    $mockAccount->shouldReceive('subscription')
        ->with(Account::SUBSCRIPTION_NAME)
        ->andReturn($mockSubscription);
    $mockAccount->shouldReceive('delete')->never();

    $owner->setRelation('account', $mockAccount);

    $response = $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    $response->assertRedirect(route('app.profile.edit'));
    $response->assertSessionHas('flash.banner', __('settings.flash.delete_failed_billing'));
    $response->assertSessionHas('flash.bannerStyle', 'danger');

    expect($owner->fresh())->not->toBeNull();
    expect(User::find($member->id))->not->toBeNull();
    expect(Account::find($accountId))->not->toBeNull();
    expect(Account::find($accountId)->subscriptions()->count())->toBe(1);
    expect(Workspace::find($workspace->id))->not->toBeNull();
    expect(Media::find($media->id))->not->toBeNull();
    expect(Invite::find($invite->id))->not->toBeNull();
    Storage::assertExists($mediaPath);
});

test('account delete cancels incomplete stripe subscriptions that are not subscribed', function (): void {
    $owner = User::factory()->create();
    $account = $owner->account;
    $accountId = $account->id;
    $member = User::factory()->create();
    $member->update(['account_id' => $accountId]);

    $account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_incomplete_'.fake()->uuid(),
        'stripe_status' => 'incomplete',
        'stripe_price' => 'price_123',
    ]);

    expect($account->fresh()->subscribed(Account::SUBSCRIPTION_NAME))->toBeFalse();

    $mockSubscription = Mockery::mock(Subscription::class);
    $mockSubscription->shouldReceive('ended')->andReturnFalse();
    $mockSubscription->shouldReceive('cancelNow')
        ->once()
        ->andThrow(new RuntimeException('stripe unavailable'));

    $mockAccount = Mockery::mock($account)->makePartial();
    $mockAccount->shouldReceive('subscription')
        ->with(Account::SUBSCRIPTION_NAME)
        ->andReturn($mockSubscription);
    $mockAccount->shouldReceive('delete')->never();

    $owner->setRelation('account', $mockAccount);

    $response = $this->actingAs($owner)->delete(route('app.profile.destroy'), [
        'password' => 'password',
    ]);

    $response->assertRedirect(route('app.profile.edit'));
    $response->assertSessionHas('flash.banner', __('settings.flash.delete_failed_billing'));

    expect($owner->fresh())->not->toBeNull();
    expect(User::find($member->id))->not->toBeNull();
    expect(Account::find($accountId))->not->toBeNull();
});

test('switching the UI language pushes the new locale to PostHog', function (): void {
    config(['services.posthog.enabled' => true, 'services.posthog.api_key' => 'phc_test_key']);
    Queue::fake();

    $user = User::factory()->create(['locale' => Locale::English]);

    $this->actingAs($user)->put(route('app.profile.language'), ['locale' => 'pt-BR']);

    expect($user->refresh()->locale)->toBe(Locale::PortugueseBrazil);

    Queue::assertPushed(
        SyncUser::class,
        fn (SyncUser $job) => $job->userId === (string) $user->id,
    );
});

test('a rejected language change pushes nothing to PostHog', function (): void {
    config(['services.posthog.enabled' => true, 'services.posthog.api_key' => 'phc_test_key']);
    Queue::fake();

    $user = User::factory()->create(['locale' => Locale::English]);

    $this->actingAs($user)
        ->put(route('app.profile.language'), ['locale' => 'fi'])
        ->assertSessionHasErrors('locale');

    Queue::assertNotPushed(SyncUser::class);
});
