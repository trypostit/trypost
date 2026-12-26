<?php

declare(strict_types=1);

use App\Actions\Admin\Account\BuildChurnRisk;
use App\Actions\Admin\Account\BuildUsageOverview;
use App\Actions\Admin\Account\CountAccountActivity;
use App\Actions\Admin\Account\ListTopAccounts;
use App\Actions\Admin\User\Profile\BuildHealth;
use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Account\LifecycleStage;
use App\Enums\Admin\Account\RiskLevel;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;

beforeEach(function (): void {
    $this->now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($this->now);
    $this->admin = admin();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

function insightsRange(string $start, string $end, string $timezone): DateRange
{
    return new DateRange(CarbonImmutable::parse($start, $timezone), CarbonImmutable::parse($end, $timezone), timezone: $timezone);
}

/**
 * An owner with a workspace and an X channel of the given status.
 *
 * @return array{0: User, 1: SocialAccount}
 */
function adminOwnerWithChannel(string $name, Status $status = Status::Connected): array
{
    $owner = workspaceOwner(['name' => $name]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X, 'status' => $status]);

    return [$owner, $channel];
}

test('usage ranks the accounts by posts, channels, automation and failures, against the period before', function (): void {
    [$busy, $busyChannel] = adminOwnerWithChannel('Busy');
    [$quiet, $quietChannel] = adminOwnerWithChannel('Quiet');
    subscribeAccount($busy->account);
    subscribeAccount($quiet->account);
    [$free] = adminOwnerWithChannel('Never paid');
    SocialAccount::factory()->count(4)->create(['workspace_id' => $free->current_workspace_id, 'platform' => Platform::X]);

    foreach (range(1, 3) as $index) {
        channelPostAt($busyChannel, $this->now->subHours($index), 'published', ['created_via' => 'api']);
    }

    channelPostAt($quietChannel, $this->now->subHour());
    channelPostAt($quietChannel, $this->now->subHour(), 'failed');
    channelPostAt($quietChannel, $this->now->subDays(10));

    $activity = CountAccountActivity::execute(insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC'));
    $usage = BuildUsageOverview::execute($activity);
    $top = ListTopAccounts::execute($activity);

    expect($usage['totals'])->toMatchArray(['active_accounts' => 2, 'posts' => 4, 'posts_per_active' => 2.0, 'channels_per_account' => 1.0])
        ->and($usage['changes'])->toMatchArray(['active_accounts' => 100.0, 'posts' => 300.0])
        ->and($top[0])->toMatchArray(['name' => 'Busy', 'posts' => 3, 'automated' => 3, 'channels' => 1, 'failed' => 0])
        ->and(collect($top)->firstWhere('name', 'Quiet'))->toMatchArray(['posts' => 1, 'failed' => 1])
        ->and(collect($usage['lifecycle']['stages'])->pluck('key')->all())
        ->toBe(collect(LifecycleStage::appAccessStages())->map->value->all());
});

test('churn risk flags the paying accounts that stopped, cancel, owe or lost their channels', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);

    [$fine, $fineChannel] = adminOwnerWithChannel('Fine');
    [$leaving, $leavingChannel] = adminOwnerWithChannel('Leaving', Status::TokenExpired);
    channelPostAt($leavingChannel, $this->now->subDays(30));
    foreach ([$fine, $leaving] as $owner) {
        subscribeAccount($owner->account, ['created_at' => $this->now->subDays(30)]);
    }
    channelPostAt($fineChannel, $this->now->subHour());
    $leaving->account->subscription()->update(['ends_at' => $this->now->addDays(5)]);

    $churn = BuildChurnRisk::execute('UTC');

    expect($churn)->toMatchArray(['subscribed' => 2, 'active_subscribers' => 1, 'at_risk' => 1, 'mrr_at_risk_cents' => 1900])
        ->and($churn['accounts'][0]['name'])->toBe('Leaving')
        ->and($churn['accounts'][0]['signals'])->toEqualCanonicalizing(['dormant', 'cancelling', 'channels_disconnected'])
        ->and($churn['accounts'][0]['stage'])->toBe(LifecycleStage::Dormant->value);
});

test('the people insights page shows usage and churn risk', function (): void {
    $this->actingAs($this->admin)
        ->get(route('admin.users.insights.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/users/Insights')
            ->has('overview.totals')
            ->missing('top')
            ->missing('churn'),
        );
});

test('top accounts and churn risk load right after the page when their tab is open, and only when asked for otherwise', function (array $query, ?array $deferred): void {
    $response = $this->actingAs($this->admin)
        ->get(route('admin.users.insights.index', $query))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('overview.totals')->missing('top')->missing('churn'));

    expect(data_get($response->viewData('page'), 'deferredProps.default'))->toBe($deferred);
})->with([
    'top accounts open' => [['tab' => 'top'], ['top']],
    'churn risk open' => [['tab' => 'churn'], ['churn']],
    'overview open' => [[], null],
]);

test('a user profile reads the account health and churn risk the way the insights do', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);

    [$owner, $channel] = adminOwnerWithChannel('Leaving', Status::TokenExpired);
    subscribeAccount($owner->account, ['ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(60)]);
    channelPostAt($channel, $this->now->subDays(40));
    channelPostAt($channel, $this->now->subDays(35), 'published', ['created_via' => 'api']);
    channelPostAt($channel, $this->now->subDays(25));
    channelPostAt($channel, $this->now->subDays(24), 'failed');

    $health = BuildHealth::execute($owner, 'UTC');

    expect($health['stage'])->toBe(LifecycleStage::Dormant->value)
        ->and($health['posts'])->toMatchArray(['sent' => 1, 'change' => -50.0, 'automated' => 0, 'failed' => 1, 'failure_rate' => 50.0])
        ->and($health['channels'])->toBe(['total' => 1, 'disconnected' => 1])
        ->and($health['risk'])->toMatchArray(['level' => 'high', 'mrr_cents' => 1900])
        ->and($health['risk']['signals'])->toEqualCanonicalizing(['dormant', 'cancelling', 'channels_disconnected']);
});

test('a user profile shows no churn risk for an account that pays nothing', function (): void {
    [$owner] = adminOwnerWithChannel('Someone');

    expect(BuildHealth::execute($owner, 'UTC')['risk'])->toBeNull();
});

test('a post the network rejected in review counts as failed, as everywhere in the admin', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    [$owner, $channel] = adminOwnerWithChannel('Rejected');
    subscribeAccount($owner->account, ['created_at' => $this->now->subDays(30)]);
    channelPostAt($channel, $this->now->subHour(), 'failed');
    Post::query()->where('social_account_id', $channel->id)->toBase()->update(['publish_status' => PublishStatus::Rejected->value]);

    $range = insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC');

    expect(collect(ListTopAccounts::execute(CountAccountActivity::execute($range)))->firstWhere('name', 'Rejected')['failed'])->toBe(1)
        ->and(BuildHealth::execute($owner, 'UTC')['posts']['failed'])->toBe(1);
});

test('usage counts a post on the day it went out in the viewer\'s zone', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    [$owner, $channel] = adminOwnerWithChannel('Night owl');
    subscribeAccount($owner->account, ['created_at' => $this->now->subDays(30)]);
    $today = $this->now->startOfDay();
    channelPostAt($channel, $today->addHour());

    $yesterday = $today->subDay()->toDateString();
    $saoPaulo = insightsRange($yesterday, $yesterday, 'America/Sao_Paulo');
    $utc = insightsRange($yesterday, $yesterday, 'UTC');

    expect(BuildUsageOverview::execute(CountAccountActivity::execute($saoPaulo))['totals']['posts'])->toBe(1)
        ->and(BuildUsageOverview::execute(CountAccountActivity::execute($utc))['totals']['posts'])->toBe(0);
});

test('the profile health counts the last 30 days of the viewer\'s own calendar, east of UTC too', function (): void {
    $this->travelTo($this->now->startOfDay()->addHours(23));
    [$owner, $channel] = adminOwnerWithChannel('Early riser');
    channelPostAt($channel, now()->subHour());

    expect(BuildHealth::execute($owner, 'Asia/Tokyo')['posts']['sent'])->toBe(1)
        ->and(BuildHealth::execute($owner, 'UTC')['posts']['sent'])->toBe(1);
});

test('a customer who subscribed again is not new again: the settling days run from their first subscription', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $owner = workspaceOwner(['name' => 'Returning']);
    subscribeAccount($owner->account, ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(400), 'ends_at' => $this->now->subDays(30)]);
    subscribeAccount($owner->account, ['created_at' => $this->now->subDays(3)]);
    $activity = new AccountActivity(sent: collect(), previousSent: collect(), automated: collect(), failed: collect(), channels: collect());

    expect(BuildChurnRisk::assess($owner->account->fresh(), LifecycleStage::Onboarding, $activity)['signals'])->toContain('no_channels');
});

test('an abandoned checkout long ago does not make a new customer settled', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $owner = workspaceOwner(['name' => 'Second try']);
    subscribeAccount($owner->account, ['stripe_status' => 'incomplete_expired', 'created_at' => $this->now->subDays(90)]);
    subscribeAccount($owner->account, ['created_at' => $this->now->subDay()]);
    $activity = new AccountActivity(sent: collect(), previousSent: collect(), automated: collect(), failed: collect(), channels: collect());

    expect(BuildChurnRisk::assess($owner->account->fresh(), LifecycleStage::Onboarding, $activity)['signals'])->not->toContain('no_channels');
});

test('each churn signal weighs into the risk level', function (array $subscription, LifecycleStage $stage, ?array $channels, array $posts, array $signals, ?string $level): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    [$owner] = adminOwnerWithChannel('Someone');
    subscribeAccount($owner->account, [...$subscription, 'created_at' => $this->now->subDays(30)]);
    [$sent, $previousSent, $failed] = $posts;
    $accountId = $owner->account_id;
    $activity = new AccountActivity(
        sent: collect([$accountId => $sent]),
        previousSent: collect([$accountId => $previousSent]),
        automated: collect(),
        failed: collect([$accountId => $failed]),
        channels: collect([$accountId => $channels])->filter(),
    );
    $risk = BuildChurnRisk::assess($owner->account->fresh(), $stage, $activity);

    expect($risk['signals'])->toEqualCanonicalizing($signals)
        ->and($risk['level'])->toBe($level)
        ->and($risk['mrr_cents'])->toBe(1900);
})->with([
    'past due' => [['stripe_status' => 'past_due'], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [5, 5, 0], ['past_due'], 'medium'],
    'cancelling' => [fn (): array => ['ends_at' => now()->addDays(5)], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [5, 5, 0], ['cancelling'], 'medium'],
    'dormant' => [[], LifecycleStage::Dormant, ['total' => 1, 'disconnected' => 0], [0, 0, 0], ['dormant'], 'medium'],
    'never posted' => [[], LifecycleStage::Connected, ['total' => 1, 'disconnected' => 0], [0, 0, 0], ['never_posted'], 'medium'],
    'no channels' => [[], LifecycleStage::Onboarding, null, [0, 0, 0], ['no_channels'], 'medium'],
    'channels broken' => [[], LifecycleStage::Active, ['total' => 2, 'disconnected' => 1], [5, 5, 0], ['channels_disconnected'], 'medium'],
    'posting paused' => [[], LifecycleStage::AtRisk, ['total' => 1, 'disconnected' => 0], [0, 0, 0], ['posting_paused'], 'low'],
    'posting dropped' => [[], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [5, 10, 0], ['posting_dropped'], 'low'],
    'posts failing' => [[], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [5, 5, 5], ['posts_failing'], 'low'],
    'several at once' => [['stripe_status' => 'past_due'], LifecycleStage::Dormant, ['total' => 1, 'disconnected' => 0], [0, 0, 0], ['past_due', 'dormant'], 'high'],
    'none' => [[], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [5, 5, 0], [], null],
    'posting stopped, but too little before to say' => [[], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [0, 4, 0], [], null],
    'failing, but too few failures to say' => [[], LifecycleStage::Active, ['total' => 1, 'disconnected' => 0], [0, 0, 4], [], null],
    'one of three channels broken' => [[], LifecycleStage::Active, ['total' => 3, 'disconnected' => 1], [5, 5, 0], [], null],
]);

test('churn risk lists the heaviest risk first, then the account paying most, and counts the levels and signals', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month'], 'price_big' => [5000, 'month']]);
    [$worst, $worstChannel] = adminOwnerWithChannel('Worst', Status::TokenExpired);
    channelPostAt($worstChannel, $this->now->subDays(30));
    [$big, $bigChannel] = adminOwnerWithChannel('Big');
    [$small, $smallChannel] = adminOwnerWithChannel('Small');
    channelPostAt($bigChannel, $this->now->subHour());
    channelPostAt($smallChannel, $this->now->subHour());

    foreach ([[$worst, 'price_123'], [$small, 'price_123'], [$big, 'price_big']] as [$owner, $price]) {
        subscribeAccount($owner->account, ['stripe_price' => $price, 'ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(30)]);
    }

    $churn = BuildChurnRisk::execute('UTC');

    expect(collect($churn['accounts'])->pluck('name')->all())->toBe(['Worst', 'Big', 'Small'])
        ->and(collect($churn['accounts'])->pluck('mrr_cents')->all())->toBe([1900, 5000, 1900])
        ->and($churn['accounts'][0])->not->toHaveKey('score')
        ->and($churn['levels'])->toEqual([RiskLevel::High->value => 1, RiskLevel::Medium->value => 2, RiskLevel::Low->value => 0])
        ->and(collect($churn['signals'])->pluck('count', 'signal')->all())->toEqual(['cancelling' => 3, 'dormant' => 1, 'channels_disconnected' => 1]);
});

test('top accounts count the channels that still publish, not the disconnected ones', function (): void {
    [$owner, $channel] = adminOwnerWithChannel('Half connected');
    SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X, 'status' => Status::TokenExpired]);
    channelPostAt($channel, $this->now->subHour());

    $top = ListTopAccounts::execute(CountAccountActivity::execute(insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC')));

    expect(collect($top)->firstWhere('user_id', $owner->id)['channels'])->toBe(1);
});

test('an account whose channels are all disconnected is not a top account by channels', function (): void {
    [$owner] = adminOwnerWithChannel('All disconnected', Status::TokenExpired);

    $top = ListTopAccounts::execute(CountAccountActivity::execute(insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC')));

    expect(collect($top)->pluck('user_id'))->not->toContain($owner->id);
});

test('usage spreads the paying accounts by how many channels they have, and every account by how many posts it sent', function (): void {
    [$one, $oneChannel] = adminOwnerWithChannel('One');
    channelPostAt($oneChannel, $this->now->subHour());
    [$two, $twoChannel] = adminOwnerWithChannel('Two');
    SocialAccount::factory()->create(['workspace_id' => $two->current_workspace_id, 'platform' => Platform::X]);
    subscribeAccount($one->account);
    subscribeAccount($two->account);
    adminOwnerWithChannel('Trial ended');

    foreach (range(1, 6) as $hours) {
        channelPostAt($twoChannel, $this->now->subHours($hours));
    }

    $usage = BuildUsageOverview::execute(CountAccountActivity::execute(insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC')));

    expect(collect($usage['channel_buckets'])->pluck('count', 'key')->all())->toBe(['1' => 1, '2-3' => 1, '4-10' => 0, '11+' => 0])
        ->and(collect($usage['channel_buckets'])->pluck('share', 'key')->all())->toBe(['1' => 50.0, '2-3' => 50.0, '4-10' => 0.0, '11+' => 0.0])
        ->and(collect($usage['post_buckets'])->pluck('count', 'key')->all())->toBe(['1-5' => 1, '6-20' => 1, '21-100' => 0, '101+' => 0]);
});

test('an account that renewed after cancelling is read through the subscription it pays now', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month'], 'price_old' => [1200, 'month']]);
    [$owner, $channel] = adminOwnerWithChannel('Renewed');
    channelPostAt($channel, $this->now->subHour());
    $renewed = subscribeAccount($owner->account, ['created_at' => $this->now->subDays(30)]);
    $cancelling = subscribeAccount($owner->account, ['stripe_price' => 'price_old', 'ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(60)]);

    $churn = BuildChurnRisk::execute('UTC');

    expect($churn)->toMatchArray(['subscribed' => 1, 'at_risk' => 0, 'mrr_at_risk_cents' => 0])
        ->and(BuildHealth::execute($owner, 'UTC')['risk'])->toBe(['signals' => [], 'level' => null, 'mrr_cents' => 1900]);
});

test('a customer who subscribed less than the settling days ago is not flagged for having no channel or post yet', function (): void {
    fakeStripeReads(['price_123' => [1900, 'month']]);
    $owner = workspaceOwner(['name' => 'Newcomer']);
    subscribeAccount($owner->account, ['created_at' => $this->now->subDays(BuildChurnRisk::SETTLING_DAYS - 4)]);

    $churn = BuildChurnRisk::execute('UTC');
    $risk = BuildHealth::execute($owner, 'UTC')['risk'];

    expect($churn)->toMatchArray(['subscribed' => 1, 'at_risk' => 0])
        ->and($risk['signals'])->toBe([])
        ->and($risk['level'])->toBeNull();
});

test('the lifecycle counts only the accounts with access, by stage', function (): void {
    [$customer, $channel] = adminOwnerWithChannel('Customer');
    subscribeAccount($customer->account);
    channelPostAt($channel, $this->now->subDay());
    [$former] = adminOwnerWithChannel('Former');
    subscribeAccount($former->account, ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    [$expired] = adminOwnerWithChannel('Expired trial');
    $expired->account->forceFill(['trial_ends_at' => $this->now->subDay()])->save();

    $lifecycle = BuildUsageOverview::execute(CountAccountActivity::execute(insightsRange($this->now->subDays(6)->toDateString(), $this->now->toDateString(), 'UTC')))['lifecycle'];

    expect($lifecycle['customers'])->toBe(1)
        ->and(collect($lifecycle['stages'])->pluck('count', 'key')->all())->toBe([
            LifecycleStage::Onboarding->value => 0,
            LifecycleStage::Connected->value => 0,
            LifecycleStage::Active->value => 1,
            LifecycleStage::AtRisk->value => 0,
            LifecycleStage::Dormant->value => 0,
        ]);
});
