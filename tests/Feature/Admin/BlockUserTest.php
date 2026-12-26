<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Actions\Admin\User\BlockUser;
use App\Actions\Admin\User\UnblockUser;
use App\Console\Commands\ProcessScheduledPosts;
use App\Enums\Post\Status as PostStatus;
use App\Jobs\PublishPost;
use App\Models\Activity;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->admin = admin();
});

function adminDueScheduledPost(Workspace $workspace, User $author): Post
{
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id]);

    return Post::factory()->forAccount($channel)->create([
        'user_id' => $author->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->subMinute(),
    ]);
}

test('blocking a user stores the reason, keeps their sessions and records it', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    DB::table('sessions')->insert([
        'id' => 'session-of-the-user',
        'user_id' => $user->id,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => 'Spam'])
        ->assertRedirect();

    $user->refresh();

    expect($user->isBlocked())->toBeTrue()
        ->and($user->blocked_reason)->toBe('Spam')
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(Activity::query()->inLog(RecordAction::LOG)->forSubject($user)->sole()->event)->toBe('user.blocked');
});

test('blocking under another session driver leaves the sessions table alone and still blocks', function (): void {
    config(['session.driver' => 'array']);
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'kept-row', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => 'Spam'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->isBlocked())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'kept-row')->exists())->toBeTrue();
});

test('the block reason is trimmed and holds 500 characters at most', function (): void {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => Str::repeat('a', 501)])
        ->assertSessionHasErrors('reason');

    expect($user->fresh()->isBlocked())->toBeFalse();

    $reason = Str::repeat('a', 500);

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => "  {$reason}  "])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->blocked_reason)->toBe($reason);
});

test('blocking needs a reason', function (): void {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($user->fresh()->isBlocked())->toBeFalse();
});

test('an admin cannot block themselves or another admin', function (): void {
    config()->set('admin.emails', [$this->admin->email, 'other@trypost.test']);
    $otherAdmin = User::factory()->unverified()->create(['email' => 'other@trypost.test']);

    $this->actingAs($this->admin)
        ->withHeader(Header::INERTIA, 'true')
        ->post(route('admin.users.block.store', $this->admin), ['reason' => 'Test'])
        ->assertForbidden()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->withHeader(Header::INERTIA, 'true')
        ->post(route('admin.users.block.store', $otherAdmin), ['reason' => 'Test'])
        ->assertForbidden()
        ->assertSessionHasNoErrors();

    expect($this->admin->fresh()->isBlocked())->toBeFalse()
        ->and($otherAdmin->fresh()->isBlocked())->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
});

test('unblocking clears the block and records it', function (): void {
    $user = User::factory()->blocked()->create();

    $this->actingAs($this->admin)
        ->delete(route('admin.users.block.destroy', $user))
        ->assertRedirect();

    expect($user->fresh()->isBlocked())->toBeFalse()
        ->and(Activity::query()->forSubject($user)->sole()->event)->toBe('user.unblocked');
});

test('blocking a blocked user keeps the first block and records nothing more', function (): void {
    $user = User::factory()->blocked('First')->create();
    $blockedAt = $user->blocked_at;

    $this->actingAs($this->admin)
        ->post(route('admin.users.block.store', $user), ['reason' => 'Second'])
        ->assertRedirect();

    $user->refresh();

    expect($user->blocked_reason)->toBe('First')
        ->and($user->blocked_at->equalTo($blockedAt))->toBeTrue()
        ->and(Activity::query()->forSubject($user)->exists())->toBeFalse();
});

test('unblocking a user who is not blocked records nothing', function (): void {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->delete(route('admin.users.block.destroy', $user))
        ->assertRedirect();

    expect(Activity::query()->forSubject($user)->exists())->toBeFalse();
});

test('blocking through a stale user snapshot preserves the first block and logs once', function (): void {
    $user = User::factory()->create();
    $otherSnapshot = $user->fresh();
    $block = app(BlockUser::class);

    $block->execute($this->admin, $user, 'First');
    $block->execute($this->admin, $otherSnapshot, 'Second');

    expect($user->fresh()->blocked_reason)->toBe('First')
        ->and(Activity::query()->forSubject($user)->sole()->event)->toBe('user.blocked');
});

test('unblocking through a stale user snapshot logs once', function (): void {
    $user = User::factory()->blocked()->create();
    $otherSnapshot = $user->fresh();
    $unblock = app(UnblockUser::class);

    $unblock->execute($this->admin, $user);
    $unblock->execute($this->admin, $otherSnapshot);

    expect($user->fresh()->isBlocked())->toBeFalse()
        ->and(Activity::query()->forSubject($user)->sole()->event)->toBe('user.unblocked');
});

test('a blocked user with the right password can sign in and only see the suspension screen', function (): void {
    $user = workspaceOwner(['blocked_at' => now()]);

    $this->followingRedirects()->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => true,
    ])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('app/auth/Blocked')
            ->where('auth.user', null)
            ->where('auth.account', null)
            ->where('auth.currentWorkspace', null)
            ->where('auth.workspaces', [])
            ->where('channels', [])
            ->missing('composer'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('login'))->assertRedirect(route('login.blocked'));
    $this->get(route('app.posts.edit', Str::uuid()))->assertRedirect(route('login.blocked'));
    $this->get(route('passport.authorizations.authorize'))->assertRedirect(route('login.blocked'));
    $this->put(route('app.profile.update'), ['name' => 'Changed'])->assertStatus(303)
        ->assertRedirect(route('login.blocked'));
    expect($user->fresh()->name)->toBe($user->name);
});

test('a wrong password does not disclose that an account is blocked', function (): void {
    $user = User::factory()->blocked()->create(['password' => 'password']);

    $this->from(route('login'))
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

test('a signed-in user sees the suspension screen until unblocked', function (string $sessionDriver): void {
    config(['session.driver' => $sessionDriver]);
    $user = workspaceOwner();
    $sessionCookie = config()->string('session.cookie');

    $login = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('app.calendar', absolute: false));
    $this->assertAuthenticatedAs($user);

    app(BlockUser::class)->execute($this->admin, $user, 'Abuse');
    Auth::forgetGuards();

    $this->withCookie($sessionCookie, $login->getCookie($sessionCookie)->getValue())
        ->get(route('app.calendar'))
        ->assertRedirect(route('login.blocked'));

    $this->assertAuthenticatedAs($user);

    app(UnblockUser::class)->execute($this->admin, $user);
    Auth::forgetGuards();

    $this->get(route('login.blocked'))->assertRedirect(route('app.calendar'));
    $this->get(route('app.profile.edit'))->assertOk();
})->with(['array', 'database']);

test('a blocked session clears the browser history once, on the way to the suspension screen', function (): void {
    $this->actingAs(User::factory()->blocked()->create())
        ->get(route('app.profile.edit'))
        ->assertRedirect(route('login.blocked'));

    $this->get(route('login.blocked'))
        ->assertViewHas('page', fn (array $page): bool => data_get($page, 'clearHistory') === true);

    $this->get(route('login.blocked'))
        ->assertViewHas('page', fn (array $page): bool => data_get($page, 'clearHistory', false) === false);
});

test('a guest opening the suspension screen is redirected to sign in', function (): void {
    $this->get(route('login.blocked'))->assertRedirect(route('login'));
});

test('a blocked user cannot use their API key', function (): void {
    $result = createApiTestToken();
    $result['user']->forceFill(['blocked_at' => now()])->save();

    $this->withHeaders(['Authorization' => "Bearer {$result['plain_token']}"])
        ->getJson(route('api.labels.index'))
        ->assertForbidden();
});

test('a blocked owner keeps their scheduled posts from publishing until unblocked', function (): void {
    Queue::fake();
    $owner = workspaceOwner();
    $post = adminDueScheduledPost($owner->currentWorkspace, $owner);
    $owner->forceFill(['blocked_at' => now()])->save();

    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertNotPushed(PublishPost::class);
    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);

    $owner->forceFill(['blocked_at' => null])->save();
    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($post));
});

test('a blocked member\'s posts wait while the owner\'s still publish', function (): void {
    Queue::fake();
    $owner = workspaceOwner();
    $member = User::factory()->blocked()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->members()->attach($member->id, membershipPivot('member'));
    $memberPost = adminDueScheduledPost($workspace, $member);
    $ownerPost = adminDueScheduledPost($workspace, $owner);

    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($ownerPost));
    Queue::assertNotPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($memberPost));
});

test('the users list filters blocked users and shows the block', function (): void {
    $blocked = User::factory()->blocked()->create();
    User::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['status' => 'blocked']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.id', $blocked->id)
            ->where('users.data.0.blocked_reason', 'Abuse')
            ->where('filters.status', 'blocked'),
        );
});
