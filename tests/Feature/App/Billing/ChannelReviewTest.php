<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\SocialAccount\DisconnectChannel;
use App\Enums\Plan\Slug;
use App\Enums\PostHog\ChannelBillingEvent;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Exceptions\Post\QueueBusyException;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Jobs\PostHog\TrackSocialAccountRemoved;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Impersonation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Stripe\ApiRequestor;
use Stripe\Exception\CardException;
use Stripe\HttpClient\ClientInterface;

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
    $this->account->update(['owner_id' => $this->owner->id]);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->owner->id, 'account_id' => $this->account->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->account);
});

function reviewLegacyAccount(int $channels): void
{
    test()->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => test()->workspace->id]);
}

function reviewMember(): User
{
    $member = User::factory()->create(['account_id' => test()->account->id]);
    test()->workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => test()->workspace->id]);

    return $member->fresh();
}

test('a legacy account above its cap is sent to the review screen', function (): void {
    reviewLegacyAccount(31);

    $this->actingAs($this->owner)->get(route('app.calendar'))->assertRedirect(route('app.billing.channels.review'));
});

test('a legacy account at its cap keeps using the app', function (): void {
    reviewLegacyAccount(30);

    $this->actingAs($this->owner)->get(route('app.calendar'))->assertOk();
});

test('billing stays open while channels need review', function (): void {
    reviewLegacyAccount(31);

    $this->actingAs($this->owner)->get(route('app.billing.index'))->assertOk();
});

test('the review screen lists every channel by workspace for the owner', function (): void {
    reviewLegacyAccount(31);

    $this->actingAs($this->owner)
        ->get(route('app.billing.channels.review'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('app/billing/ChannelsReview')
            ->where('included', 30)
            ->where('channelCount', 31)
            ->where('canAct', true)
            ->has('workspaces', 1)
            ->has('workspaces.0.channels', 31));
});

test('a member sees the review screen naming the owner and cannot act', function (): void {
    reviewLegacyAccount(31);

    $this->actingAs(reviewMember())
        ->get(route('app.billing.channels.review'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canAct', false)
            ->where('ownerName', $this->owner->name));
});

test('a member on the review screen never receives the workspaces and channels of the account', function (): void {
    reviewLegacyAccount(31);

    $this->actingAs(reviewMember())
        ->get(route('app.billing.channels.review'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workspaces', []));
});

test('the review screen leaves for billing once nothing needs review', function (): void {
    reviewLegacyAccount(30);

    $this->actingAs($this->owner)->get(route('app.billing.channels.review'))->assertRedirect(route('app.billing.index'));
});

test('moving charges every channel on the per-channel plan', function (): void {
    reviewLegacyAccount(31);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->once()
        ->withArgs(fn ($account): bool => $account->is($this->account));

    $this->actingAs($this->owner)
        ->post(route('app.billing.channels.review.move'))
        ->assertRedirect(route('app.billing.index'));
});

test('a refused card on the move stays on the review screen with the reason', function (): void {
    reviewLegacyAccount(31);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->andThrow(ChannelChargeRefused::chargeRefused(CardException::factory('Your card was declined.', 402)));

    $this->actingAs($this->owner)
        ->from(route('app.billing.channels.review'))
        ->post(route('app.billing.channels.review.move'))
        ->assertRedirect(route('app.billing.channels.review'))
        ->assertSessionHasErrors(['channels' => __('billing.channels.errors.move_refused')]);
});

test('removing channels deletes them with their posts', function (): void {
    reviewLegacyAccount(31);
    $channels = $this->workspace->socialAccounts()->take(2)->get();
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id, 'social_account_id' => $channels->first()->id]);

    $this->actingAs($this->owner)
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertRedirect(route('app.billing.channels.review'));

    expect($this->workspace->socialAccounts()->count())->toBe(29)
        ->and(Post::find($post->id))->toBeNull();
});

test('removing channels tracks each one as removed, like disconnecting it from its settings', function (): void {
    enablePostHog();
    Bus::fake([TrackSocialAccountRemoved::class]);
    reviewLegacyAccount(31);
    $channels = $this->workspace->socialAccounts()->take(2)->get();

    $this->actingAs($this->owner)
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertRedirect(route('app.billing.channels.review'));

    Bus::assertDispatchedTimes(TrackSocialAccountRemoved::class, 2);
    Bus::assertDispatched(TrackSocialAccountRemoved::class, fn (TrackSocialAccountRemoved $job): bool => $job->userId === (string) $this->owner->id
        && $job->socialAccountId === (string) $channels->first()->id);
});

test('removing channels gives back what a move from another tab already charged', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    reviewLegacyAccount(31);
    $channels = $this->workspace->socialAccounts()->take(2)->get();

    $this->actingAs($this->owner)
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertRedirect(route('app.billing.channels.review'));

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $this->owner->account_id);
});

test('removing channels while their queue is busy keeps them and says why', function (): void {
    reviewLegacyAccount(31);
    Bus::fake([CaptureAccountEvent::class]);
    $channels = $this->workspace->socialAccounts()->take(2)->get();
    $this->mock(DisconnectChannel::class)->shouldReceive('execute')->andThrow(new QueueBusyException);

    $this->actingAs($this->owner)
        ->from(route('app.billing.channels.review'))
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertRedirect(route('app.billing.channels.review'))
        ->assertSessionHasErrors(['channels' => __('posts.errors.queue_busy')]);

    expect($this->workspace->socialAccounts()->count())->toBe(31);
    Bus::assertNotDispatched(CaptureAccountEvent::class);
});

test('a busy queue on a later channel still gives back the channels already removed', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    reviewLegacyAccount(31);
    $channels = $this->workspace->socialAccounts()->take(2)->get();
    $this->partialMock(DisconnectChannel::class, function (MockInterface $disconnect): void {
        $disconnect->shouldReceive('execute')->once()->ordered()->passthru();
        $disconnect->shouldReceive('execute')->once()->ordered()->andThrow(new QueueBusyException);
    });

    $this->actingAs($this->owner)
        ->from(route('app.billing.channels.review'))
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertSessionHasErrors(['channels' => __('posts.errors.queue_busy')]);

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $this->owner->account_id);
});

test('removing channels once nothing needs review leaves for billing without removing any', function (): void {
    reviewLegacyAccount(30);
    $channels = $this->workspace->socialAccounts()->take(2)->get();

    $this->actingAs($this->owner)
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => $channels->pluck('id')->all()])
        ->assertRedirect(route('app.billing.index'));

    expect($this->workspace->socialAccounts()->count())->toBe(30);
});

test('a past due account is told to update its card before moving from the review', function (): void {
    reviewLegacyAccount(31);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->andThrow(ChannelChargeRefused::pastDue());

    $this->actingAs($this->owner)
        ->from(route('app.billing.channels.review'))
        ->post(route('app.billing.channels.review.move'))
        ->assertSessionHasErrors(['channels' => __('billing.channels.errors.past_due')]);
});

test('removing a channel of another account is refused', function (): void {
    reviewLegacyAccount(31);
    $other = SocialAccount::factory()->create();

    $this->actingAs($this->owner)
        ->delete(route('app.billing.channels.review.destroy'), ['channels' => [$other->id]])
        ->assertSessionHasErrors('channels.0');

    expect($other->fresh())->not->toBeNull();
});

test('cancelling opens the billing portal on the cancel-now flow', function (): void {
    config(['cashier.secret' => 'sk_test_fake', 'cashier.portal_cancel_now' => 'bpc_cancel_now']);
    reviewLegacyAccount(31);
    $this->account->forceFill(['stripe_id' => 'cus_review'])->save();
    $subscription = $this->account->subscription();
    $client = new class implements ClientInterface
    {
        /** @var array<string, mixed> */
        public array $params = [];

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $this->params = $params;

            return [json_encode(['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.test/session']), 200, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    $this->actingAs($this->owner)
        ->post(route('app.billing.channels.review.cancel'))
        ->assertRedirect('https://billing.stripe.test/session');

    expect(data_get($client->params, 'configuration'))->toBe('bpc_cancel_now')
        ->and(data_get($client->params, 'flow_data.type'))->toBe('subscription_cancel')
        ->and(data_get($client->params, 'flow_data.subscription_cancel.subscription'))->toBe($subscription->stripe_id)
        ->and(data_get($client->params, 'return_url'))->toBe(route('app.billing.index'));
});

test('opening the cancel link from another site neither tracks a cancellation nor reaches Stripe', function (): void {
    reviewLegacyAccount(31);
    Bus::fake([CaptureAccountEvent::class]);

    $this->actingAs($this->owner)->get(route('app.billing.channels.review.cancel'))->assertMethodNotAllowed();

    Bus::assertNotDispatched(CaptureAccountEvent::class);
});

test('a member cannot move, remove or cancel', function (): void {
    reviewLegacyAccount(31);
    $member = reviewMember();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($member)->post(route('app.billing.channels.review.move'))->assertForbidden();
    $this->actingAs($member)->delete(route('app.billing.channels.review.destroy'), ['channels' => []])->assertForbidden();
    $this->actingAs($member)->post(route('app.billing.channels.review.cancel'))->assertForbidden();
});

test('moving or cancelling once nothing needs review leaves for billing without touching Stripe', function (): void {
    reviewLegacyAccount(30);
    Bus::fake([CaptureAccountEvent::class]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)->post(route('app.billing.channels.review.move'))->assertRedirect(route('app.billing.index'));
    $this->actingAs($this->owner)->post(route('app.billing.channels.review.cancel'))->assertRedirect(route('app.billing.index'));

    Bus::assertNotDispatched(CaptureAccountEvent::class);
});

test('an admin impersonating the owner never acts', function (): void {
    reviewLegacyAccount(31);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->withSession([Impersonation::SESSION_KEY => 'admin-id'])
        ->post(route('app.billing.channels.review.move'))
        ->assertForbidden();
});

test('each review choice is tracked', function (string $method, string $route, array $data, ChannelBillingEvent $event, array $properties): void {
    config(['cashier.secret' => 'sk_test_fake']);
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    reviewLegacyAccount(31);
    $this->account->forceFill(['stripe_id' => 'cus_review'])->save();
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan');
    ApiRequestor::setHttpClient(new class implements ClientInterface
    {
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            return [json_encode(['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.test/session']), 200, []];
        }
    });
    $data = $data === [] ? [] : ['channels' => $this->workspace->socialAccounts()->take(2)->pluck('id')->all()];

    $this->actingAs($this->owner)->call($method, route($route), $data);

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->event === $event
        && $job->accountId === $this->account->id
        && $job->properties === $properties);
})->with([
    'moved' => ['POST', 'app.billing.channels.review.move', [], ChannelBillingEvent::ReviewMoved, ['channels' => 31]],
    'reduced' => ['DELETE', 'app.billing.channels.review.destroy', ['channels'], ChannelBillingEvent::ReviewReduced, ['removed' => 2]],
    'cancelled' => ['POST', 'app.billing.channels.review.cancel', [], ChannelBillingEvent::ReviewCancelled, ['channels' => 31]],
]);

test('a self-hosted install above a legacy cap is never sent to review', function (): void {
    config(['trypost.self_hosted' => true]);
    reviewLegacyAccount(35);

    $this->actingAs($this->owner)->get(route('app.calendar'))->assertOk();
    $this->actingAs($this->owner)->get(route('app.billing.channels.review'))->assertRedirect(route('app.billing.index'));
});
