<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Billing\ChannelRefusalReason;
use App\Enums\Plan\Slug;
use App\Enums\SocialAccount\Platform;
use App\Events\TelegramChannelConnected;
use App\Events\TelegramConnectFailed;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Jobs\PostHog\TrackSocialAccountConnected;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\Telegram\TelegramConnectCode;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Payment;
use Stripe\PaymentIntent as StripePaymentIntent;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config([
        'trypost.platforms.telegram.bot_token' => 'TESTTOKEN',
        'trypost.platforms.telegram.bot_username' => 'TryPostBot',
        'trypost.platforms.telegram.webhook_secret' => 'shh-secret',
    ]);

    $this->workspace = Workspace::factory()->create();
    $this->user = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
        'account_id' => $this->workspace->account_id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->refresh();
});

function telegramUpdate(string $code, array $chat = []): array
{
    return [
        'channel_post' => [
            'message_id' => 5,
            'chat' => array_merge([
                'id' => -1001234567890,
                'title' => 'My Channel',
                'username' => 'mychannel',
                'type' => 'channel',
            ], $chat),
            'text' => "/connect {$code}",
        ],
    ];
}

it('issues a signed connect code carrying the workspace', function (): void {
    $response = $this->actingAs($this->user)
        ->postJson(route('app.social.telegram.connect'))
        ->assertOk()
        ->assertJsonStructure(['code', 'nonce', 'bot_username', 'bot_url', 'expires_at']);

    expect($response->json('bot_username'))->toBe('TryPostBot')
        ->and($response->json('bot_url'))->toBe(config('trypost.platforms.telegram.deep_link').'/TryPostBot');
    expect(data_get(TelegramConnectCode::decode($response->json('code')), 'workspace_id'))
        ->toBe($this->workspace->id);
    expect($response->json('nonce'))
        ->toBe(data_get(TelegramConnectCode::decode($response->json('code')), 'nonce'));
});

it('links the channel when the webhook receives a matching /connect', function (): void {
    Http::fake();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    $account = SocialAccount::where('workspace_id', $this->workspace->id)
        ->where('platform', Platform::Telegram)
        ->first();

    expect($account)->not->toBeNull();
    expect($account->platform_user_id)->toBe('-1001234567890');
    expect($account->display_name)->toBe('My Channel');
    expect($account->username)->toBe('mychannel');
    expect(data_get($account->meta, 'chat_id'))->toBe('-1001234567890');
    expect(data_get($account->meta, 'connect_nonce'))
        ->toBe(data_get(TelegramConnectCode::decode($code), 'nonce'));
});

it('stores the channel photo as the account avatar on connect', function (): void {
    Storage::fake();

    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => true, 'result' => ['photo' => ['big_file_id' => 'BIGFILE']]], 200),
        '*/botTESTTOKEN/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/file_1.jpg']], 200),
        '*/file/botTESTTOKEN/photos/file_1.jpg' => Http::response('image-bytes', 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    $account = SocialAccount::where('platform', Platform::Telegram)->first();

    expect($account->getRawOriginal('avatar_url'))->not->toBeNull();
});

it('links a private channel that has no username', function (): void {
    Http::fake();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code, ['username' => null]))
        ->assertNoContent();

    $account = SocialAccount::where('platform', Platform::Telegram)->first();

    expect($account->username)->toBeNull();
    expect($account->display_name)->toBe('My Channel');
    expect(data_get($account->meta, 'username'))->toBeNull();
});

it('connects a second telegram channel alongside the first', function (): void {
    Http::fake();

    SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1009999999999',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(2);
    expect(
        SocialAccount::where('platform', Platform::Telegram)->where('platform_user_id', '-1001234567890')->exists()
    )->toBeTrue();
});

it('reconnects an existing telegram channel', function (): void {
    Http::fake();

    SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1001234567890',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(1);
    expect(
        SocialAccount::where('platform', Platform::Telegram)->where('platform_user_id', '-1001234567890')->count()
    )->toBe(1);
});

it('issues a connect code that carries the reconnect card', function (): void {
    $account = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1009999999999',
    ]);

    $response = $this->actingAs($this->user)
        ->postJson(route('app.social.telegram.connect', ['reconnect' => $account->id]))
        ->assertOk();

    expect(data_get(TelegramConnectCode::decode($response->json('code')), 'reconnect_id'))->toBe($account->id);
});

it('keeps the reconnect card on its own chat when a different channel posts the code', function (): void {
    Http::fake();
    Event::fake([TelegramConnectFailed::class]);

    $account = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1009999999999',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15), $account->id);

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    Event::assertDispatched(
        TelegramConnectFailed::class,
        fn (TelegramConnectFailed $event): bool => $event->reason === 'wrong_chat'
    );

    expect($this->workspace->socialAccounts()->count())->toBe(1)
        ->and($account->fresh()->platform_user_id)->toBe('-1009999999999')
        ->and(Cache::has("telegram:connect:{$code}"))->toBeFalse();
});

it('lets the user retry in the right chat with the same code', function (): void {
    Http::fake();

    $account = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1001234567890',
        'username' => 'stale',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15), $account->id);

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code, ['id' => -1009999999999]))
        ->assertNoContent();

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($account->fresh()->platform_user_id)->toBe('-1001234567890')
        ->and($this->workspace->socialAccounts()->count())->toBe(1);
});

it('reconnects the card when its own chat posts the code', function (): void {
    Http::fake();

    $account = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1001234567890',
        'username' => 'stale',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15), $account->id);

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(1)
        ->and($account->fresh()->platform_user_id)->toBe('-1001234567890')
        ->and($account->fresh()->id)->toBe($account->id);
});

it('consumes the code once so it cannot be replayed for another chat', function (): void {
    Http::fake();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code, ['id' => -1001111111111]))
        ->assertNoContent();

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code, ['id' => -1002222222222]))
        ->assertNoContent();

    expect(SocialAccount::where('platform', Platform::Telegram)->count())->toBe(1);
    expect(
        SocialAccount::where('platform', Platform::Telegram)->where('platform_user_id', '-1001111111111')->exists()
    )->toBeTrue();
});

it('stores reaction counts on the matching post from a reaction update', function (): void {
    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account)->published()->create([
        'user_id' => $this->user->id,
        'platform_post_id' => '42',
    ]);

    $update = [
        'message_reaction_count' => [
            'chat' => ['id' => -1001234567890],
            'message_id' => 42,
            'reactions' => [
                ['type' => ['type' => 'emoji', 'emoji' => '👍'], 'total_count' => 12],
                ['type' => ['type' => 'emoji', 'emoji' => '❤️'], 'total_count' => 5],
            ],
        ],
    ];

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), $update)
        ->assertNoContent();

    expect(data_get($post->fresh()->meta, 'reactions'))
        ->toBe([['type' => '👍', 'count' => 12], ['type' => '❤️', 'count' => 5]]);
});

it('does not store reactions on a post from a different channel with the same message id', function (): void {
    $otherAccount = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1009999999999',
        'meta' => ['chat_id' => '-1009999999999', 'username' => 'other', 'type' => 'channel'],
    ]);
    $post = Post::factory()->forAccount($otherAccount)->published()->create([
        'user_id' => $this->user->id,
        'platform_post_id' => '42',
    ]);

    $update = [
        'message_reaction_count' => [
            'chat' => ['id' => -1001234567890],
            'message_id' => 42,
            'reactions' => [['type' => ['type' => 'emoji', 'emoji' => '👍'], 'total_count' => 9]],
        ],
    ];

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), $update)
        ->assertNoContent();

    expect(data_get($post->fresh()->meta, 'reactions'))->toBeNull();
});

it('labels custom emoji reactions with a fallback', function (): void {
    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account)->published()->create([
        'user_id' => $this->user->id,
        'platform_post_id' => '77',
    ]);

    $update = [
        'message_reaction_count' => [
            'chat' => ['id' => -1001234567890],
            'message_id' => 77,
            'reactions' => [['type' => ['type' => 'custom_emoji', 'custom_emoji_id' => '555'], 'total_count' => 3]],
        ],
    ];

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), $update)
        ->assertNoContent();

    expect(data_get($post->fresh()->meta, 'reactions'))
        ->toBe([['type' => 'Custom', 'count' => 3]]);
});

it('connects without an avatar when the channel has no photo', function (): void {
    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => true, 'result' => []], 200),
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    $account = SocialAccount::where('platform', Platform::Telegram)->first();

    expect($account)->not->toBeNull();
    expect($account->getRawOriginal('avatar_url'))->toBeNull();
});

it('rejects the webhook without the secret token', function (): void {
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertForbidden();
});

it('ignores the webhook for a tampered or expired code', function (): void {
    $expired = TelegramConnectCode::issue($this->workspace->id, now()->subMinute());

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($expired))
        ->assertNoContent();

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate('not-a-valid-code'))
        ->assertNoContent();

    expect(SocialAccount::where('platform', Platform::Telegram)->count())->toBe(0);
});

it('broadcasts to the workspace with the nonce when a channel connects', function (): void {
    Event::fake([TelegramChannelConnected::class]);
    Http::fake();

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));
    $nonce = data_get(TelegramConnectCode::decode($code), 'nonce');

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    Event::assertDispatched(
        TelegramChannelConnected::class,
        fn (TelegramChannelConnected $event) => $event->workspaceId === $this->workspace->id
            && $event->nonce === $nonce
            && $event->created === true
            && $event->accountId === SocialAccount::where('platform', Platform::Telegram)->value('id'),
    );
});

it('does not broadcast when the code is tampered or already used', function (): void {
    Event::fake([TelegramChannelConnected::class]);

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate('not-a-valid-code'))
        ->assertNoContent();

    Event::assertNotDispatched(TelegramChannelConnected::class);
});

it('verifies a connected telegram account via getChat', function (): void {
    config(['trypost.platforms.telegram.bot_token' => 'TESTTOKEN']);

    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);

    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => true, 'result' => ['id' => -1001234567890]], 200),
    ]);

    expect(app(ConnectionVerifier::class)->verify($account))->toBeTrue();
});

it('throws TokenExpiredException when getChat reports the chat is no longer reachable', function (): void {
    config(['trypost.platforms.telegram.bot_token' => 'TESTTOKEN']);

    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);

    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => false, 'description' => 'chat not found'], 400),
    ]);

    expect(fn () => app(ConnectionVerifier::class)->verify($account))
        ->toThrow(TokenExpiredException::class);

    // Telegram has no per-account refresh flow (one bot token shared across
    // every connected account) — a confirmed rejection must not trigger a
    // second, identical getChat call against that shared budget.
    Http::assertSentCount(1);
});

it('throws PlatformUnavailableException when getChat fails transiently', function (): void {
    config(['trypost.platforms.telegram.bot_token' => 'TESTTOKEN']);

    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);

    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => false, 'description' => 'Internal Server Error'], 500),
    ]);

    expect(fn () => app(ConnectionVerifier::class)->verify($account))
        ->toThrow(PlatformUnavailableException::class);
});

it('throws PlatformUnavailableException, not TokenExpiredException, when the shared bot token is rejected', function (): void {
    config(['trypost.platforms.telegram.bot_token' => 'TESTTOKEN']);

    $account = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);

    // 401 means the app-wide TELEGRAM_BOT_TOKEN is misconfigured — every
    // Telegram-connected account would fail identically. It is not evidence
    // that THIS account's connection is broken, so it must not disconnect it.
    Http::fake([
        '*/botTESTTOKEN/getChat*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401),
    ]);

    expect(fn () => app(ConnectionVerifier::class)->verify($account))
        ->toThrow(PlatformUnavailableException::class);
});

it('registers the webhook via the artisan command', function (): void {
    Http::fake([
        '*/botTESTTOKEN/setWebhook' => Http::response(['ok' => true, 'result' => true], 200),
    ]);

    $this->artisan('telegram:set-webhook')->assertSuccessful();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/setWebhook')
            && $request['secret_token'] === 'shh-secret'
            && str_contains($request['url'], 'telegram/webhook');
    });
});

it('reports a busy connect instead of letting the webhook fail', function (): void {
    Http::fake();
    Event::fake([TelegramConnectFailed::class]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));
    $lock = Cache::lock("social_connect:{$this->workspace->id}:telegram", 10);

    expect($lock->get())->toBeTrue();

    try {
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
            ->postJson(route('telegram.webhook'), telegramUpdate($code))
            ->assertNoContent();
    } finally {
        $lock->release();
    }

    Event::assertDispatched(
        TelegramConnectFailed::class,
        fn (TelegramConnectFailed $event): bool => $event->reason === 'busy'
    );

    expect($this->workspace->socialAccounts()->count())->toBe(0);
});

it('telegram connection uses source telegram', function (): void {
    enablePostHog();
    Http::fake();
    Bus::fake([TrackSocialAccountConnected::class]);

    $owner = User::factory()->create(['account_id' => $this->workspace->account_id]);
    $this->workspace->account->update(['owner_id' => $owner->id]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    $account = SocialAccount::where('platform', Platform::Telegram)->firstOrFail();

    Bus::assertDispatchedOnce(TrackSocialAccountConnected::class);
    Bus::assertDispatched(TrackSocialAccountConnected::class, fn (TrackSocialAccountConnected $job): bool => $job->socialAccountId === (string) $account->id
        && $job->userId === null
        && $job->source === TrackSocialAccountConnected::SOURCE_TELEGRAM);
});

it('a telegram reconnect does not dispatch connected', function (): void {
    enablePostHog();
    Http::fake();
    Bus::fake([TrackSocialAccountConnected::class]);

    $account = SocialAccount::factory()->telegram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '-1001234567890',
    ]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15), $account->id);

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    Bus::assertNotDispatched(TrackSocialAccountConnected::class);
});

it('a telegram connection still succeeds when tracking it fails', function (): void {
    enablePostHog();
    Http::fake();
    failDispatchOf(TrackSocialAccountConnected::class);

    $owner = User::factory()->create(['account_id' => $this->workspace->account_id]);
    $this->workspace->account->update(['owner_id' => $owner->id]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect(SocialAccount::where('platform', Platform::Telegram)->exists())->toBeTrue();
});

it('a telegram connection does not dispatch connected when PostHog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);
    Http::fake();
    Bus::fake([TrackSocialAccountConnected::class]);

    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect(SocialAccount::where('platform', Platform::Telegram)->exists())->toBeTrue();
    Bus::assertNotDispatched(TrackSocialAccountConnected::class);
});

function telegramBilledAccount(Workspace $workspace, int $billed, int $channels): void
{
    config(['trypost.self_hosted' => false]);
    $workspace->account->update(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    subscribeAccount($workspace->account, ['quantity' => $billed]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => $workspace->id]);
}

it('charges a new channel past the subscription when the code is posted', function (): void {
    Http::fake();
    telegramBilledAccount($this->workspace, 6, 6);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn ($account, int $channels): bool => $channels === 7);
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(7);
});

it('charges nothing when a used code is posted again in another chat', function (): void {
    Http::fake();
    telegramBilledAccount($this->workspace, 6, 6);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();
    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code, ['id' => -1009999999999]))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(7);
});

it('gives the charge back when a charged chat could not be linked', function (): void {
    Http::fake();
    Bus::fake([ShrinkChannelQuantity::class]);
    Event::fake([TelegramConnectFailed::class]);
    telegramBilledAccount($this->workspace, 6, 6);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));
    $lock = Cache::lock("social_connect:{$this->workspace->id}:telegram", 10);

    expect($lock->get())->toBeTrue();

    try {
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
            ->postJson(route('telegram.webhook'), telegramUpdate($code))
            ->assertNoContent();
    } finally {
        $lock->release();
    }

    expect($this->workspace->socialAccounts()->count())->toBe(6);
    Bus::assertDispatched(ShrinkChannelQuantity::class);
});

it('reports a refused card when the code is posted', function (): void {
    Http::fake();
    Event::fake([TelegramConnectFailed::class]);
    telegramBilledAccount($this->workspace, 6, 6);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->andThrow(ChannelChargeRefused::chargeRefused(
        IncompletePayment::paymentMethodRequired(new Payment(StripePaymentIntent::constructFrom(['id' => 'pi_1', 'status' => 'requires_payment_method']))),
    ));
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(6);
    Event::assertDispatched(TelegramConnectFailed::class, fn (TelegramConnectFailed $event): bool => $event->reason === 'charge_refused');
});

it('refuses a new channel when the code is posted on an account that cannot pay for it', function (Closure $setUp, ChannelRefusalReason $reason): void {
    Http::fake();
    Event::fake([TelegramConnectFailed::class]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');
    $setUp($this->workspace);
    $before = $this->workspace->socialAccounts()->count();
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe($before);
    Event::assertDispatched(TelegramConnectFailed::class, fn (TelegramConnectFailed $event): bool => $event->reason === $reason->value);
})->with([
    'a past due subscription' => [function (Workspace $workspace): void {
        telegramBilledAccount($workspace, 6, 6);
        $workspace->account->subscription('default')->update(['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);
    }, ChannelRefusalReason::PastDue],
    'no subscription past the included channels' => [function (Workspace $workspace): void {
        config(['trypost.self_hosted' => false]);
        SocialAccount::factory()->count(5)->create(['workspace_id' => $workspace->id]);
    }, ChannelRefusalReason::NotCovered],
]);

it('refuses a legacy account at its cap when the code is posted', function (): void {
    Http::fake();
    Event::fake([TelegramConnectFailed::class]);
    config(['trypost.self_hosted' => false]);
    $this->workspace->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($this->workspace->account, ['quantity' => 1]);
    SocialAccount::factory()->count(30)->create(['workspace_id' => $this->workspace->id]);
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(30);
    Event::assertDispatched(TelegramConnectFailed::class, fn (TelegramConnectFailed $event): bool => $event->reason === 'not_covered');
});

it('links a new channel its plan already covers', function (): void {
    Http::fake();
    telegramBilledAccount($this->workspace, 6, 5);
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(6);
});

it('refreshes a chat already connected even when the plan is full', function (): void {
    Http::fake();
    telegramBilledAccount($this->workspace, 6, 5);
    SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id, 'platform_user_id' => '-1001234567890']);
    $code = TelegramConnectCode::issue($this->workspace->id, now()->addMinutes(15));

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')
        ->postJson(route('telegram.webhook'), telegramUpdate($code))
        ->assertNoContent();

    expect($this->workspace->socialAccounts()->count())->toBe(6)
        ->and(SocialAccount::where('platform_user_id', '-1001234567890')->value('display_name'))->toBe('My Channel');
});
