<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Stripe\Exception\CardException;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);
});

function channelsReviewOwner(int $channels): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $user->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($user->account);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => $workspace->id]);

    return $user->fresh();
}

test('an owner above the cap removes channels until the plan covers them and goes back to the app', function () {
    $owner = channelsReviewOwner(32);
    $this->actingAs($owner);

    $page = visit(route('app.calendar'));
    waitFor($page, '@channels-review');

    $page->assertPathIs((string) parse_url(route('app.billing.channels.review'), PHP_URL_PATH))
        ->assertMissing('@channels-review-channels');
    waitForState($page, '@channels-review-continue', 'element.disabled');

    $page->click('@channels-review-remove');
    waitFor($page, '@channels-review-channels');
    $page->assertSeeIn('@channels-review-still-to-remove', __('billing.channels.review.remove_needed', ['count' => 2]));
    waitForState($page, '@channels-review-continue', 'element.disabled');

    $channels = $owner->currentWorkspace->socialAccounts()->take(2)->pluck('id');
    $page->click("@channels-review-channel-{$channels[0]}")
        ->click("@channels-review-channel-{$channels[1]}");
    waitForGone($page, '@channels-review-still-to-remove');
    waitForState($page, '@channels-review-continue', '! element.disabled');

    $page->click('@channels-review-continue');
    waitForOpen($page, '@channels-review-remove-dialog');
    $page->assertSee(__('billing.channels.review.remove_confirm_title', ['count' => 2]));

    $page->click('@channels-review-remove-confirm');
    waitForPath($page, (string) parse_url(route('app.billing.index'), PHP_URL_PATH));

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(30);

    $page->assertNoJavaScriptErrors();
});

test('an owner above the cap moves to the plan billed per channel after seeing the price', function () {
    $owner = channelsReviewOwner(31);
    $this->actingAs($owner);
    $this->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(new ChannelCharge('$80.00', '$97.00'));
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn (Account $account, int $channels): bool => $channels === 31);

    $page = visit(route('app.billing.channels.review'));
    waitFor($page, '@channels-review-move');
    $page->click('@channels-review-move')
        ->assertSeeIn('@channels-review-continue', __('billing.channels.review.move_button'))
        ->click('@channels-review-continue');
    waitFor($page, '@channel-charge-due-now');

    $page->assertSeeIn('@channel-charge-monthly', '$97.00')
        ->assertSeeIn('@channel-charge-due-now', '$80.00');
    waitForState($page, '@channel-charge-confirm', 'element.disabled');

    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitForPath($page, (string) parse_url(route('app.billing.index'), PHP_URL_PATH));

    $page->assertNoJavaScriptErrors();
});

test('the channel list counts the picks and finds a channel by name', function () {
    $owner = channelsReviewOwner(33);
    $channel = $owner->currentWorkspace->socialAccounts()->first();
    $channel->update(['display_name' => 'Bakery Lisbon']);
    $this->actingAs($owner);

    $page = visit(route('app.billing.channels.review'));
    waitFor($page, '@channels-review-remove');
    $page->click('@channels-review-remove');
    waitFor($page, '@channels-review-channels');

    $page->assertSeeIn('@channels-review-progress', __('billing.channels.review.remove_progress', ['selected' => 0, 'needed' => 3]));

    $page->type('@channels-review-search', 'bakery lisbon');
    waitForCount($page, '[data-testid^="channels-review-channel-"]', 1);
    $page->click("@channels-review-channel-{$channel->id}");
    waitForText($page, '@channels-review-progress', __('billing.channels.review.remove_progress', ['selected' => 1, 'needed' => 3]));

    $page->clear('@channels-review-search')->type('@channels-review-search', 'nothing like this');
    waitFor($page, '@channels-review-empty');
    $page->assertSeeIn('@channels-review-empty', __('billing.channels.review.remove_empty'));

    $page->clear('@channels-review-search');
    waitForCount($page, '[data-testid^="channels-review-channel-"]', 33);
    waitForState($page, "@channels-review-channel-{$channel->id} [role=\"checkbox\"]", "element.getAttribute('aria-checked') === 'true'");

    $page->assertNoJavaScriptErrors();
});

test('a declined card on the move keeps the review screen and says the plan did not change', function () {
    $owner = channelsReviewOwner(31);
    $this->actingAs($owner);
    $this->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(new ChannelCharge('$80.00', '$97.00'));
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')
        ->andThrow(ChannelChargeRefused::declined(CardException::factory('Your card was declined.', 402)));

    $page = visit(route('app.billing.channels.review'));
    waitFor($page, '@channels-review-move');
    $page->click('@channels-review-move')->click('@channels-review-continue');
    waitFor($page, '@channel-charge-due-now');
    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitForText($page, '@channels-review-error', __('billing.channels.errors.move_refused'));

    $page->assertPathIs((string) parse_url(route('app.billing.channels.review'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('a member above the cap is told the owner decides, without being asked to choose', function () {
    $owner = channelsReviewOwner(31);
    $member = User::factory()->create(['account_id' => $owner->account_id]);
    $owner->currentWorkspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $owner->current_workspace_id]);
    $this->actingAs($member->fresh());

    $page = visit(route('app.calendar'));
    waitFor($page, '@channels-review-member');

    $page->assertSeeIn('@channels-review-member', __('billing.channels.review.member_body', ['owner' => $owner->name]))
        ->assertSee(__('billing.channels.review.member_description', ['count' => 31, 'included' => 30]))
        ->assertDontSee(__('billing.channels.review.description', ['count' => 31, 'included' => 30]))
        ->assertMissing('@channels-review-move')
        ->assertNoJavaScriptErrors();
});
