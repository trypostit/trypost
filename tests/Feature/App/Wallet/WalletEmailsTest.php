<?php

declare(strict_types=1);

use App\Actions\Post\FinalizePostPublication;
use App\Actions\Post\RetryPostForUser;
use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Billing\Currency;
use App\Enums\Post\Status as PostStatus;
use App\Enums\User\Locale;
use App\Enums\User\TimeFormat;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\SendNotification;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\SendWalletPostsBlockedDigest;
use App\Mail\PostPublishFailed;
use App\Mail\WalletAutoToppedUp;
use App\Mail\WalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Mail\WalletLowBalance;
use App\Mail\WalletPostsAtRisk;
use App\Mail\WalletPostsBlocked;
use App\Mail\WalletToppedUp;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Support\Social\ThreadProgress;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletLock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Cache::flush();
});

function walletEmailOwner(array $walletAttributes = []): array
{
    $owner = workspaceOwner(['timezone' => 'UTC']);
    $workspace = $owner->currentWorkspace;
    $wallet = Wallet::factory()->create(['account_id' => $workspace->account_id, ...$walletAttributes]);
    subscribeAccount($wallet->account);
    $channel = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);

    return [$owner, $workspace, $wallet, $channel];
}

function blockedXPost(SocialAccount $channel, User $owner, CarbonImmutable $failedAt): Post
{
    return Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create([
        'user_id' => $owner->id,
        'content' => '<p>Launch day</p>',
        'publication_updated_at' => $failedAt,
    ]);
}

test('each wallet email renders its amounts in every checked locale', function (Locale $locale): void {
    [, , $wallet, $channel] = walletEmailOwner([
        'balance_micros' => Micros::fromDollars(30),
        'auto_top_up_monthly_limit_micros' => Micros::fromDollars(400),
    ]);
    $post = Post::factory()->forAccount($channel)->scheduled()->create(['content' => '<p>Hello</p>']);

    $topUp = (new WalletToppedUp(Micros::fromDollars(25), $wallet->balance_micros))->locale($locale->value);
    $topUp->assertSeeInHtml('$25.00');
    $topUp->assertSeeInHtml('$30.00');

    $autoToppedUp = (new WalletAutoToppedUp(Micros::fromDollars(25), '4242', Micros::fromDollars(300), $wallet->balance_micros, $wallet->auto_top_up_monthly_limit_micros))->locale($locale->value);
    $autoToppedUp->assertSeeInHtml('•••• 4242');
    $autoToppedUp->assertSeeInHtml('$300.00');
    $autoToppedUp->assertSeeInHtml('$400.00');

    (new WalletAutoTopUpFailed($wallet->balance_micros))->locale($locale->value)->assertSeeInHtml('$30.00');
    $limitReached = (new WalletAutoTopUpLimitReached(Micros::fromDollars(390), Micros::fromDollars(400), Micros::fromDollars(25), $wallet->balance_micros))->locale($locale->value);
    $limitReached->assertSeeInHtml('$390.00');
    $limitReached->assertSeeInHtml('$400.00');
    $limitReached->assertSeeInHtml('$25.00');
    (new WalletLowBalance($wallet->balance_micros))->locale($locale->value)->assertSeeInHtml('$30.00');

    $atRisk = (new WalletPostsAtRisk($wallet->account->owner, [$post->id], Micros::fromDollars(2), $wallet->balance_micros))->locale($locale->value);
    $atRisk->assertSeeInHtml('$2.00');
    $atRisk->assertSeeInHtml($channel->accountDisplayName());

    $blocked = (new WalletPostsBlocked($wallet->balance_micros, 15_000, [$post->id]))->locale($locale->value);
    $blocked->assertSeeInHtml('$30.00');
    $blocked->assertSeeInHtml('Hello');
    $blocked->assertSeeInHtml(route('app.posts.index', ['tab' => 'sent', 'post' => $post->id]));
})->with([Locale::English, Locale::PortugueseBrazil]);

test('the blocked X posts email shows each post as plain text and names a post without text', function (): void {
    [, , $wallet, $channel] = walletEmailOwner();
    $withText = Post::factory()->forAccount($channel)->scheduled()->create(['content' => '<p>Tom &amp; Jerry&#39;s launch</p>']);
    $withoutText = Post::factory()->forAccount($channel)->scheduled()->create(['content' => '']);

    $blocked = new WalletPostsBlocked($wallet->balance_micros, 30_000, [$withText->id, $withoutText->id]);

    $blocked->assertSeeInHtml("Tom & Jerry's launch");
    $blocked->assertDontSeeInHtml('&amp;amp;');
    $blocked->assertSeeInHtml(__('mail.post_preview.no_text'));
});

test('the posts at risk email counts several posts per channel and lists their times', function (): void {
    [$owner, $workspace, $wallet, $channel] = walletEmailOwner();
    $owner->update(['time_format' => TimeFormat::TwentyFourHour]);
    $otherChannel = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $day = now('UTC')->addDay()->startOfDay();
    $morning = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $day->setTime(9, 0)]);
    $afternoon = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $day->setTime(15, 30)]);
    $other = Post::factory()->forAccount($otherChannel)->scheduled()->create(['scheduled_at' => $day->setTime(11, 0)]);

    $atRisk = new WalletPostsAtRisk($wallet->account->fresh()->owner, [$afternoon->id, $morning->id, $other->id], Micros::fromDollars(1), 0);

    $atRisk->assertHasSubject('3 scheduled X posts may not publish');
    $atRisk->assertSeeInHtml('2 posts scheduled: 09:00, 15:30 (UTC)');
    $atRisk->assertSeeInHtml('1 post scheduled: 11:00 (UTC)');
    $atRisk->assertSeeInHtml($otherChannel->accountDisplayName());
});

test('the posts at risk email leaves out a post that became a draft after it was queued', function (): void {
    [, , $wallet, $channel] = walletEmailOwner();
    $day = now('UTC')->addDay()->startOfDay();
    $scheduled = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $day->setTime(9, 0)]);
    $drafted = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => $day->setTime(15, 30)]);
    $atRisk = new WalletPostsAtRisk($wallet->account->fresh()->owner, [$scheduled->id, $drafted->id], Micros::fromDollars(1), 0);

    $drafted->forceFill(['status' => PostStatus::Draft, 'scheduled_at' => null])->save();

    $atRisk->assertHasSubject('1 scheduled X post may not publish');
    $atRisk->assertSeeInHtml('1 post scheduled');
});

test('the posts at risk email is not sent once none of its posts is still scheduled', function (): void {
    [$owner, , $wallet, $channel] = walletEmailOwner();
    $post = Post::factory()->forAccount($channel)->scheduled()->create();
    $atRisk = new WalletPostsAtRisk($wallet->account->fresh()->owner, [$post->id], Micros::fromDollars(1), 0);

    $post->forceFill(['status' => PostStatus::PendingApproval, 'scheduled_at' => null])->save();
    Mail::to($owner)->sendNow($atRisk);

    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(0);
});

test('the blocked X posts email lists every post it counts', function (): void {
    [, , $wallet, $channel] = walletEmailOwner();
    $first = Post::factory()->forAccount($channel)->scheduled()->create(['content' => '<p>First launch</p>']);
    $second = Post::factory()->forAccount($channel)->scheduled()->create(['content' => '<p>Second launch</p>']);

    $blocked = new WalletPostsBlocked(0, 30_000, [$first->id, $second->id]);

    $blocked->assertHasSubject("2 X posts weren't published: not enough funds");
    $blocked->assertSeeInHtml('First launch');
    $blocked->assertSeeInHtml('Second launch');
    $blocked->assertSeeInHtml(route('app.posts.index', ['tab' => 'sent', 'post' => $second->id]));
});

test('an automatic top-up without a monthly limit shows only the month total', function (): void {
    $mailable = new WalletAutoToppedUp(Micros::fromDollars(25), '4242', Micros::fromDollars(75), Micros::fromDollars(30), null);

    $mailable->assertSeeInHtml('$75.00');
    $mailable->assertDontSeeInHtml(' of $');
});

test('a balance holding a fraction of a cent is emailed in whole cents, while a cost keeps its fraction', function (): void {
    $balanceMicros = 14_995_000;

    (new WalletLowBalance($balanceMicros))->assertHasSubject('Your balance is low: $14.99');

    collect([
        new WalletToppedUp(Micros::fromDollars(25), $balanceMicros),
        new WalletAutoToppedUp(Micros::fromDollars(25), '4242', Micros::fromDollars(25), $balanceMicros, null),
        new WalletAutoTopUpFailed($balanceMicros),
        new WalletAutoTopUpLimitReached(Micros::fromDollars(390), Micros::fromDollars(400), Micros::fromDollars(25), $balanceMicros),
        new WalletLowBalance($balanceMicros),
        new WalletPostsBlocked($balanceMicros, 15_000, []),
    ])->each(fn (Mailable $mail) => $mail->assertSeeInHtml('$14.99')->assertDontSeeInHtml('$14.995'));

    (new WalletPostsBlocked($balanceMicros, 15_000, []))->assertSeeInHtml('$0.015');
});

test('the balance emails speak of the balance, never a wallet', function (): void {
    (new WalletToppedUp(Micros::fromDollars(25), Micros::fromDollars(30)))->assertHasSubject('We added $25.00 to your balance');
    (new WalletAutoToppedUp(Micros::fromDollars(25), '4242', Micros::fromDollars(25), Micros::fromDollars(30), null))->assertHasSubject('We added $25.00 to your balance automatically');
    (new WalletLowBalance(Micros::fromDollars(3)))->assertHasSubject('Your balance is low: $3.00');

    collect(Locale::cases())->each(function (Locale $locale): void {
        $copy = collect(trans('mail', [], $locale->value))
            ->only(['wallet_topped_up', 'wallet_auto_topped_up', 'wallet_auto_top_up_failed', 'wallet_auto_top_up_limit_reached', 'wallet_low_balance', 'wallet_posts_at_risk', 'wallet_posts_blocked'])
            ->flatten()
            ->implode(' ');

        expect($copy)->not->toMatch('/wallet|محفظ|πορτοφ|billetera|portefeuille|dompet|portafoglio|ウォレット|지갑|portfel|carteira|кошел|cüzdan|гаман|钱包/iu');
    });
});

test('three X posts blocked in one hour queue one digest and no failed-post email', function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::now('UTC')->startOfHour()->addMinutes(10));
    [$owner, , $wallet, $channel] = walletEmailOwner();

    foreach (range(1, 3) as $ignored) {
        $post = Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create(['user_id' => $owner->id, 'status' => PostStatus::Publishing]);

        app(FinalizePostPublication::class)->handle($post);
    }

    Queue::assertPushed(SendWalletPostsBlockedDigest::class, 1);
    Queue::assertPushed(SendWalletPostsBlockedDigest::class, fn (SendWalletPostsBlockedDigest $digest): bool => $digest->delay->equalTo(now()->startOfHour()->addHour()));
    Queue::assertNotPushed(SendNotification::class);

    $job = new SendWalletPostsBlockedDigest($wallet->account, now()->startOfHour());
    $hour = now()->startOfHour()->toIso8601String();
    expect($job->uniqueId())->toBe("{$wallet->account_id}:{$hour}");
});

test('a thread blocked for balance after its first post went out emails the members and stays out of the digest', function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::now('UTC')->startOfHour()->addMinutes(10));
    [$owner, , $wallet, $channel] = walletEmailOwner();
    $thread = Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create([
        'user_id' => $owner->id,
        'status' => PostStatus::Publishing,
        'meta' => ['thread_replies' => ['Second']],
        'error_context' => ['category' => ErrorCategory::InsufficientBalance->value, ThreadProgress::KEY => [['hash' => 'root', 'id' => '1900']]],
    ]);

    app(FinalizePostPublication::class)->handle($thread);

    Queue::assertPushed(SendNotification::class, 1);
    Queue::assertNotPushed(SendWalletPostsBlockedDigest::class);
    expect(app(RetryPostForUser::class)->canRetry($thread->fresh()))->toBeTrue();

    Mail::fake();
    $blocked = blockedXPost($channel, $owner, now());
    app()->call([new SendWalletPostsBlockedDigest($wallet->account, now()->startOfHour()), 'handle']);

    Mail::assertQueued(WalletPostsBlocked::class, fn (WalletPostsBlocked $mail): bool => $mail->postIds === [$blocked->id]);
});

test('the digest lists the posts blocked in that hour in one email', function (): void {
    Mail::fake();
    $hour = CarbonImmutable::now('UTC')->startOfHour()->subHour();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    blockedXPost($channel, $owner, $hour->addMinutes(5));
    blockedXPost($channel, $owner, $hour->addMinutes(30));
    blockedXPost($channel, $owner, $hour->addMinutes(55));
    blockedXPost($channel, $owner, $hour->subHours(2));

    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour), 'handle']);

    Mail::assertQueued(WalletPostsBlocked::class, 1);
    Mail::assertQueued(WalletPostsBlocked::class, fn (WalletPostsBlocked $mail): bool => count($mail->postIds) === 3
        && $mail->costMicros === 3 * Operation::XPostCreate->priceMicros()
        && $mail->hasTo($owner->email));
});

test('an account without an active subscription is never asked by email to add funds', function (string $endSubscription): void {
    Mail::fake();
    $hour = CarbonImmutable::now('UTC')->startOfHour();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    creditWallet($wallet, 10_000_000);
    setWalletBalanceThroughLedger($wallet, 100_000);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3), 'content' => '<p>Read https://example.com/launch</p>']);
    blockedXPost($channel, $owner, $hour->addMinutes(5));
    $endSubscription($wallet->account);

    CheckWalletBalance::dispatchSync($wallet);
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();
    app()->call([new SendWalletPostsBlockedDigest($wallet->account->fresh(), $hour), 'handle']);

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
})->with(['on the no-card trial' => 'putOnGenericTrial', 'cancelled' => 'cancelStripeSubscription']);

test('an X post blocked for balance on an account without a subscription emails the members that it failed', function (string $endSubscription): void {
    Queue::fake();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    $endSubscription($wallet->account);
    $post = Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create(['user_id' => $owner->id, 'status' => PostStatus::Publishing]);

    app(FinalizePostPublication::class)->handle($post);

    Queue::assertPushed(SendNotification::class, fn (SendNotification $notification): bool => $notification->mailable instanceof PostPublishFailed);
    Queue::assertNotPushed(SendWalletPostsBlockedDigest::class);
})->with(['on the no-card trial' => 'putOnGenericTrial', 'cancelled' => 'cancelStripeSubscription']);

test('the digest sends nothing when no post was blocked in that hour', function (): void {
    Mail::fake();
    [, , $wallet] = walletEmailOwner();

    app()->call([new SendWalletPostsBlockedDigest($wallet->account, CarbonImmutable::now('UTC')->startOfHour()), 'handle']);

    Mail::assertNothingQueued();
});

test('scheduled X posts the balance cannot cover warn the owner once', function (): void {
    Mail::fake();
    [$owner, , $wallet, $channel] = walletEmailOwner(['balance_micros' => 100_000]);
    $contentWithLink = '<p>Read https://example.com/launch</p>';
    $first = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3), 'content' => $contentWithLink]);
    $second = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(6), 'content' => $contentWithLink]);
    $later = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(30), 'content' => $contentWithLink]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
    Mail::assertQueued(WalletPostsAtRisk::class, fn (WalletPostsAtRisk $mail): bool => $mail->hasTo($owner->email)
        && $mail->costMicros === 400_000
        && collect($mail->postIds)->sort()->values()->all() === collect([$first->id, $second->id])->sort()->values()->all());

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
    Mail::assertQueued(WalletPostsAtRisk::class, fn (WalletPostsAtRisk $mail): bool => ! collect($mail->postIds)->contains($later->id));
});

test('a covered balance or a working auto top-up sends no warning', function (array $wallet): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner($wallet);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertNothingQueued();
})->with([
    'balance covers it' => [['balance_micros' => 1_000_000]],
    'auto top-up on' => [['balance_micros' => 0, 'auto_top_up_enabled' => true, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 10_000_000, 'auto_top_up_payment_method_id' => 'pm_saved_card']],
    'auto top-up in flight past its limit' => [['balance_micros' => 0, 'auto_top_up_enabled' => true, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 10_000_000, 'auto_top_up_monthly_limit_micros' => 10_000_000, 'auto_top_up_payment_method_id' => 'pm_saved_card', 'auto_top_up_pending_at' => now(), 'auto_top_up_pending_amount_micros' => 10_000_000]],
]);

test('an auto top-up that would not fire before the posts or not fund them still warns', function (array $wallet, int $posts): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner([
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => 5_000_000,
        'auto_top_up_amount_micros' => 10_000_000,
        'auto_top_up_payment_method_id' => 'pm_saved_card',
        ...$wallet,
    ]);
    Post::factory()->forAccount($channel)->scheduled()->count($posts)->create(['scheduled_at' => now()->addHours(3), 'content' => '<p>Read https://example.com/launch</p>']);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
})->with([
    'balance above the threshold' => [['balance_micros' => 5_100_000], 26],
    'top-up smaller than the posts' => [['balance_micros' => 0], 51],
    'top-up in flight smaller than the posts' => [['balance_micros' => 0, 'auto_top_up_pending_at' => now(), 'auto_top_up_pending_amount_micros' => 10_000_000], 51],
]);

test('an auto top-up in reais covers the posts only while Stripe gives a rate', function (?float $exchangeRate, int $warnings): void {
    Mail::fake();
    fakeStripeFxQuote($exchangeRate);
    [, , , $channel] = walletEmailOwner(['balance_micros' => 0, 'auto_top_up_enabled' => true, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 10_000_000, 'auto_top_up_payment_method_id' => 'pm_saved_card', 'auto_top_up_currency' => Currency::Brl]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, $warnings);
})->with([
    'with a rate' => [5.4321, 0],
    'without a rate' => [null, 1],
]);

test('an auto top-up in reais already reserved covers the posts without a rate', function (): void {
    Mail::fake();
    fakeStripeFxQuote(null);
    [, , , $channel] = walletEmailOwner([
        'balance_micros' => 0,
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => 5_000_000,
        'auto_top_up_amount_micros' => 10_000_000,
        'auto_top_up_payment_method_id' => 'pm_saved_card',
        'auto_top_up_currency' => Currency::Brl,
        'auto_top_up_pending_at' => now(),
        'auto_top_up_pending_amount_micros' => 10_000_000,
        'auto_top_up_pending_payment' => ['currency' => 'brl', 'amount' => 54_321, 'rate' => 5.4321, 'payment_method' => 'pm_saved_card'],
    ]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertNothingQueued();
    expect(stripeFxQuoteRequests())->toBeEmpty();
});

test('posts at risk in two workspaces of one account are summed in one email', function (): void {
    Mail::fake();
    [$owner, $workspace, , $channel] = walletEmailOwner(['balance_micros' => 10_000]);
    $secondWorkspace = Workspace::factory()->create(['account_id' => $workspace->account_id, 'user_id' => $owner->id]);
    $secondChannel = SocialAccount::factory()->x()->create(['workspace_id' => $secondWorkspace->id]);
    $first = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);
    $second = Post::factory()->forAccount($secondChannel)->scheduled()->create(['scheduled_at' => now()->addHours(4)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
    Mail::assertQueued(WalletPostsAtRisk::class, fn (WalletPostsAtRisk $mail): bool => $mail->costMicros === 30_000
        && collect($mail->postIds)->sort()->values()->all() === collect([$first->id, $second->id])->sort()->values()->all());
});

test('an auto top-up without a saved card still warns', function (): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner(['balance_micros' => 0, 'auto_top_up_enabled' => true, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 10_000_000]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
});

test('a failed auto top-up still warns', function (): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner([
        'balance_micros' => 0,
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => 5_000_000,
        'auto_top_up_amount_micros' => 10_000_000,
        'auto_top_up_failed_at' => now(),
    ]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
});

test('with the wallet off the unfunded posts check never runs', function (): void {
    $event = scheduledEvent('wallets:warn-x-posts-at-risk');

    expect($event->filtersPass(app()))->toBeTrue();

    config()->set('trypost.wallet.enabled', false);

    expect($event->filtersPass(app()))->toBeFalse();
});

test('the unfunded posts check runs every hour', function (): void {
    $events = scheduledEvents('wallets:warn-x-posts-at-risk');

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe(cronOf(fn (Event $event): Event => $event->hourly()));
});

test('a post failing just before the hour turns is reported once, by the digest of the hour it failed in', function (): void {
    Queue::fake();
    Mail::fake();
    $hour = CarbonImmutable::now('UTC')->startOfHour();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    $late = Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create([
        'user_id' => $owner->id,
        'status' => PostStatus::Publishing,
        'publication_updated_at' => $hour->subSecond(),
    ]);
    $this->travelTo($hour->addMinutes(1));

    app(FinalizePostPublication::class)->handle($late);

    Queue::assertPushed(SendWalletPostsBlockedDigest::class, fn (SendWalletPostsBlockedDigest $job): bool => $job->hourStartsAt->equalTo($hour->subHour()));

    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour->subHour()), 'handle']);
    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour), 'handle']);

    Mail::assertQueued(WalletPostsBlocked::class, 1);
    Mail::assertQueued(WalletPostsBlocked::class, fn (WalletPostsBlocked $mail): bool => $mail->postIds === [$late->id]);
});

test('a second digest for an hour already sent sends nothing', function (): void {
    Mail::fake();
    $hour = CarbonImmutable::now('UTC')->startOfHour();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    blockedXPost($channel, $owner, $hour->addMinutes(10));
    $this->travelTo($hour->addHour()->addMinutes(1));

    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour), 'handle']);
    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour), 'handle']);

    Mail::assertQueued(WalletPostsBlocked::class, 1);
});

test('two digests never repeat a post', function (): void {
    Mail::fake();
    $hour = CarbonImmutable::now('UTC')->startOfHour();
    [$owner, , $wallet, $channel] = walletEmailOwner();
    $first = blockedXPost($channel, $owner, $hour->subMinutes(10));
    $this->travelTo($hour->addMinutes(5));
    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour->subHour()), 'handle']);

    $this->travelTo($hour->addMinutes(20));
    $second = blockedXPost($channel, $owner, $hour->addMinutes(10));
    $this->travelTo($hour->addHour()->addMinutes(1));
    app()->call([new SendWalletPostsBlockedDigest($wallet->account, $hour), 'handle']);

    $sent = Mail::queued(WalletPostsBlocked::class)->map(fn (WalletPostsBlocked $mail): array => $mail->postIds)->all();
    expect($sent)->toBe([[$first->id], [$second->id]]);
});

test('a post that was covered is listed once the balance no longer covers the posts after it', function (): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner(['balance_micros' => 500_000]);
    $contentWithLink = '<p>Read https://example.com/launch</p>';
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3), 'content' => $contentWithLink]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();
    Mail::assertNothingQueued();

    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(4), 'content' => $contentWithLink]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(5), 'content' => $contentWithLink]);
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, fn (WalletPostsAtRisk $mail): bool => $mail->costMicros === 600_000 && count($mail->postIds) === 3);
});

test('a post already warned about is not listed again in the next warning', function (): void {
    Mail::fake();
    [, , $wallet, $channel] = walletEmailOwner(['balance_micros' => 0]);
    $warned = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    $new = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(4)]);
    Cache::forget("wallet:posts-at-risk-account:{$wallet->account_id}");
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    $listed = Mail::queued(WalletPostsAtRisk::class)->map(fn (WalletPostsAtRisk $mail): array => $mail->postIds)->all();
    $costs = Mail::queued(WalletPostsAtRisk::class)->map(fn (WalletPostsAtRisk $mail): int => $mail->costMicros)->all();

    expect($listed)->toBe([[$warned->id], [$new->id]])
        ->and($costs)->toBe([15_000, 30_000]);
});

test('an account is warned about unfunded posts at most once a day', function (): void {
    Mail::fake();
    [, , , $channel] = walletEmailOwner(['balance_micros' => 0]);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(4)]);
    $this->travelTo(now()->addHour());
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);

    $this->travelTo(now()->addDay());
    $next = Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);
    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 2);
    Mail::assertQueued(WalletPostsAtRisk::class, fn (WalletPostsAtRisk $mail): bool => $mail->postIds === [$next->id]);
});

test('an account whose wallet was never created fails the unfunded posts check instead of making one up', function (): void {
    Mail::fake();
    [, $workspace, $wallet, $channel] = walletEmailOwner();
    $wallet->delete();
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    expect(fn () => $this->artisan('wallets:warn-x-posts-at-risk')->run())->toThrow(TypeError::class);

    Mail::assertNothingQueued();
    expect(Wallet::query()->where('account_id', $workspace->account_id)->exists())->toBeFalse();
});

test('an auto top-up that would pass its monthly limit does not cover the posts', function (): void {
    Mail::fake();
    [, , $wallet, $channel] = walletEmailOwner([
        'balance_micros' => 0,
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => 5_000_000,
        'auto_top_up_amount_micros' => 10_000_000,
        'auto_top_up_monthly_limit_micros' => 10_000_000,
        'auto_top_up_payment_method_id' => 'pm_saved_card',
    ]);
    WalletLock::run($wallet->id, fn (Wallet $locked): WalletTransaction => app(RecordWalletEntry::class)->withoutBalanceCheck($locked, TransactionType::AutoTopUp, 10_000_000));
    setWalletBalanceThroughLedger($wallet, 0);
    Post::factory()->forAccount($channel)->scheduled()->create(['scheduled_at' => now()->addHours(3)]);

    $this->artisan('wallets:warn-x-posts-at-risk')->assertSuccessful();

    Mail::assertQueued(WalletPostsAtRisk::class, 1);
});
