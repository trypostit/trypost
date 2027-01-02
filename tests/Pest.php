<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\StoreInboxMedia;
use App\Actions\Wallet\RecordWalletEntry;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Dto\Inbox\InboxSyncRead;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\MessageLimit;
use App\Dto\Inbox\SentMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Enums\Plan\Slug;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\Goal;
use App\Enums\User\Persona;
use App\Enums\User\PreviousSoftware;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\TransactionType;
use App\Features\Inbox;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Inbox\StoreInboxMediaJob;
use App\Jobs\Media\ImportRemoteMedia;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\UpdatePostTool;
use App\Models\AccessToken;
use App\Models\Account;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Services\Http\HostResolver;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\InboxDrivers;
use App\Services\Social\Meta\PublishingQuota;
use App\Support\ChannelPermissions;
use App\Support\Social\PendingConnection;
use App\Support\Social\Poll;
use App\Support\Wallet\WalletLock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Laravel\Cashier\Events\WebhookReceived;
use Laravel\Mcp\Server\Testing\TestResponse as McpTestResponse;
use Laravel\Pennant\Feature;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\Invoice as StripeInvoice;
use Stripe\Subscription as StripeSubscription;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\BrowserTestCase;
use Tests\FakeStripeFxQuoteClient;
use Tests\FakeStripeReadClient;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        Http::preventStrayRequests();
        ApiRequestor::setHttpClient(null);
        fakePwnedPasswords();
        fakeChatGptEgressRanges();
        withoutPublishingQuota();
        Queue::fake([BootstrapAccountAnalytics::class, StoreInboxMediaJob::class]);
        Feature::define('inbox', true);
    })
    ->in('Feature', 'Unit');

pest()->extend(BrowserTestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        fakePwnedPasswords();
        Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
        config(['trypost.tours.enabled' => false]);
        Feature::define('inbox', true);
    })
    ->in('Browser');

pest()->in('Feature/Admin', 'Browser/Admin')
    ->beforeEach(fn () => config()->set('trypost.self_hosted', false));

pest()->in('Feature/App/Wallet', 'Browser/App/Wallet')
    ->beforeEach(fn () => config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]));

pest()->in('Feature/App/Social')
    ->beforeEach(fn () => Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]));

/*
|--------------------------------------------------------------------------
| Test Impact Analysis
|--------------------------------------------------------------------------
|
| Only re-run tests affected by local changes, replaying cached results for
| the rest. Scoped to local runs via "locally()" — automatically skipped on
| CI (or when the "--ci" flag is passed), which always runs the full suite.
|
*/

pest()->tia()->locally();

/*
|--------------------------------------------------------------------------
| Browser Timeout
|--------------------------------------------------------------------------
|
| CI runs the browser suite with four processes per runner, so an action can
| wait longer than the plugin's 5 seconds before its element is ready. This is
| the ceiling of each wait, not a delay.
|
*/

pest()->browser()->timeout(15000);

/*
|--------------------------------------------------------------------------
| Browser Traces
|--------------------------------------------------------------------------
|
| On CI each browser test records a Playwright trace, kept only when the test
| fails, in tests/Browser/Traces (uploaded with the screenshots). Open one
| with `npx playwright show-trace <file>.zip`. Set here and not with --trace,
| which does not reach the parallel workers.
|
*/

if (filled(getenv('CI'))) {
    pest()->browser()->trace(open: false);
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** @param Closure(Event): Event $frequency */
function cronOf(Closure $frequency): string
{
    return $frequency((new Schedule)->call(fn (): null => null))->expression;
}

/**
 * Issue a real Passport personal access token bound to a workspace and return
 * the plain JWT string. Use the returned token in `Authorization: Bearer ...`
 * to exercise the auth:api + workspace.token middleware stack.
 */
function strongPassword(): string
{
    return 'Tr7#pass-Word-2026';
}

function compromisedPassword(): string
{
    return 'Compromised#Pass-2026';
}

function fakePwnedPasswords(): void
{
    $hash = strtoupper(sha1(compromisedPassword()));

    Http::fake([
        'api.pwnedpasswords.com/range/*' => fn (HttpClientRequest $request) => Http::response(
            str_ends_with($request->url(), substr($hash, 0, 5)) ? substr($hash, 5).':42' : '',
        ),
    ]);
}

/**
 * OpenAI's published ChatGPT egress ranges, answered from the
 * testing.chatgpt_egress_ranges config so a test can change them after the
 * global fake is registered. null answers a failed read.
 *
 * @param  list<mixed>|null  $ranges
 */
function fakeChatGptEgressRanges(?array $ranges = []): void
{
    config(['testing.chatgpt_egress_ranges' => $ranges]);

    Http::fake([
        config('trypost.mcp_chatgpt_ip_ranges_url') => fn () => config('testing.chatgpt_egress_ranges') === null
            ? Http::response('', 500)
            : Http::response([
                'prefixes' => collect(config('testing.chatgpt_egress_ranges'))->map(fn (mixed $range): array => ['ipv4Prefix' => $range])->all(),
            ]),
    ]);
}

function withoutPublishingQuota(): void
{
    app()->instance(PublishingQuota::class, new class extends PublishingQuota
    {
        public function remaining(SocialAccount $account): ?int
        {
            return null;
        }
    });
}

function fakePublishingQuota(?callable $response = null): void
{
    app()->forgetInstance(PublishingQuota::class);

    $response ??= fn () => Http::response([
        'data' => [['quota_usage' => 0, 'config' => ['quota_total' => 100, 'quota_duration' => 86400]]],
    ]);

    $answer = fn (HttpClientRequest $request): mixed => $response($request);

    Http::fake([
        '*/content_publishing_limit*' => $answer,
        '*/threads_publishing_limit*' => $answer,
    ]);
}

function passportToken(User $user, Workspace $workspace, array $scopes = []): string
{
    $result = $user->createToken('Test', $scopes);

    AccessToken::find($result->token->id)
        ->forceFill(['workspace_id' => $workspace->id])
        ->saveQuietly();

    return $result->accessToken;
}

/**
 * Create a workspace + owner + Passport token suitable for hitting the public
 * API. Drop-in replacement for the legacy `createXApiToken` helpers.
 *
 * @param  array{workspace?: Workspace}  $overrides
 * @return array{plain_token: string, workspace: Workspace, user: User}
 */
function createApiTestToken(array $overrides = []): array
{
    $workspace = data_get($overrides, 'workspace');

    if (! $workspace) {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
        ]);
        $workspace->members()->attach($user->id, membershipPivot('admin'));
        $user->update(['current_workspace_id' => $workspace->id]);
    } else {
        $user = $workspace->owner ?? User::factory()->create([
            'account_id' => $workspace->account_id,
        ]);

        if ($workspace->account && $workspace->account->owner_id !== $user->id) {
            $workspace->account->update(['owner_id' => $user->id]);
        }
    }

    return [
        'plain_token' => passportToken($user, $workspace),
        'workspace' => $workspace,
        'user' => $user,
    ];
}

/**
 * Pivot columns for a workspace membership: an admin, a member who publishes
 * directly, or a member whose posts need approval.
 *
 * @return array{is_admin: bool, requires_approval: bool}
 */
function membershipPivot(string $access): array
{
    return match ($access) {
        'admin' => ['is_admin' => true, 'requires_approval' => false],
        'member' => ['is_admin' => false, 'requires_approval' => false],
        'approval' => ['is_admin' => false, 'requires_approval' => true],
    };
}

/**
 * A user on the workspace's account, attached with the given access and
 * switched to that workspace.
 *
 * @param  array<string, mixed>  $attributes
 */
function workspaceMember(Workspace $workspace, string $access = 'member', array $attributes = []): User
{
    $user = User::factory()->create(['account_id' => $workspace->account_id, ...$attributes]);
    $workspace->members()->attach($user->id, membershipPivot($access));
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->fresh();
}

/**
 * A user on the workspace's account whose current workspace is this one but
 * who is not a member of it.
 */
function workspaceOutsider(Workspace $workspace): User
{
    $user = User::factory()->create(['account_id' => $workspace->account_id]);
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->fresh();
}

/**
 * Create an account on the Workspace plan with an active subscription on the
 * given Stripe price, plus N workspaces. Used by the billing-cycle tests.
 *
 * @param  array<string, mixed>  $subscriptionAttributes
 */
function billingAccount(string $price, array $subscriptionAttributes = [], int $workspaces = 1): Account
{
    $plan = Plan::where('slug', Slug::Socials)->firstOrFail();
    $plan->update([
        'stripe_monthly_price_id' => 'price_month',
        'stripe_yearly_price_id' => 'price_year',
    ]);

    $account = Account::factory()->create([
        'plan_id' => $plan->id,
        'trial_ends_at' => null,
    ]);

    $account->subscriptions()->create(array_merge([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_'.fake()->uuid(),
        'stripe_status' => 'active',
        'stripe_price' => $price,
        'quantity' => $workspaces,
    ], $subscriptionAttributes));

    Workspace::factory()->count($workspaces)->create(['account_id' => $account->id]);

    return $account->refresh();
}

/**
 * The session a connect start route leaves behind: the network, the workspace,
 * the card being reconnected and where to return.
 */
function startSocialConnect(Workspace|string $workspace, Platform $platform, SocialAccount|string|null $reconnect = null, ?string $returnTo = null): PendingConnection
{
    $workspace = $workspace instanceof Workspace ? $workspace : Workspace::query()->findOrFail($workspace);

    return PendingConnection::start($platform, $workspace, $reconnect instanceof SocialAccount ? $reconnect->id : $reconnect, $returnTo);
}

/**
 * "Finish connection" on the confirmation page, with every offered identity not
 * already connected unless a selection is given.
 *
 * @param  array<int, string>|null  $identities
 */
function finishSocialConnect(Platform $platform, ?array $identities = null): TestResponse
{
    return test()->post(route('app.social.connect.finish', $platform), [
        'identities' => $identities ?? array_values(array_diff(
            PendingConnection::current()?->identityKeys() ?? [],
            PendingConnection::current()?->lockedIdentityKeys() ?? [],
        )),
    ]);
}

/**
 * Finish goes back to the page the connection started from (the channels list
 * when none was given) and flashes the channel it connected: the given one,
 * else any channel of the test workspace.
 */
function assertFinishedConnecting(TestResponse $response, ?SocialAccount $channel = null, ?string $returnUrl = null): TestResponse
{
    $response->assertRedirect($returnUrl ?? PendingConnection::defaultReturnUrl());

    $accountId = data_get(session(SessionKey::FLASH_DATA), 'connectedChannel.accountId');

    if ($channel !== null) {
        expect($accountId)->toBe($channel->id);

        return $response;
    }

    expect(SocialAccount::query()->whereKey((string) $accountId)->exists())->toBeTrue('Finish flashed no connected channel');

    return $response;
}

/**
 * The ids of the posts the last composer save created, from its `createdPosts` flash.
 *
 * @return list<string>
 */
function createdPostIds(): array
{
    return Arr::pluck(data_get(session(SessionKey::FLASH_DATA), 'createdPosts', []), 'id');
}

function connectFlowAdmin(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->fresh();
}

/**
 * The network's consent screen sends the browser straight back to the callback,
 * with the query a real network would add, and the login it returns.
 *
 * @param  array<string, string>  $callbackQuery
 */
function stubConnectProvider(string $driver, string $callbackRoute, array $callbackQuery, ?SocialiteUser $login, string $fragment = ''): void
{
    $stub = Mockery::mock();
    $stub->shouldReceive('redirect')->andReturn(Mockery::mock([
        'getTargetUrl' => route($callbackRoute, $callbackQuery).$fragment,
    ]));

    if ($login === null) {
        $stub->shouldReceive('user')->andThrow(new RuntimeException('Token exchange failed'));
    } else {
        $stub->shouldReceive('user')->andReturn($login);
    }

    $stub->shouldIgnoreMissing($stub);

    Socialite::shouldReceive('driver')->with($driver)->andReturn($stub);
}

/**
 * @param  array<int, string>  $scopes
 */
function connectXLogin(string $id = 'x-brand', array $scopes = ['tweet.read', 'tweet.write', 'users.read']): SocialiteUser
{
    $login = new SocialiteUser;
    $login->map(['id' => $id, 'nickname' => 'brand', 'name' => 'Brand on X', 'avatar' => null]);
    $login->setToken('x-access-token')->setRefreshToken('x-refresh-token')->setExpiresIn(7200)->setApprovedScopes($scopes);

    return $login;
}

/**
 * An X login that comes straight back from the consent screen, with the X API
 * the connection reads once it is stored.
 *
 * @param  array<int, string>  $scopes
 * @param  array<string, string>  $callbackQuery
 */
function fakeXConnect(string $id = 'x-brand', array $scopes = ['tweet.read', 'tweet.write', 'users.read'], array $callbackQuery = ['code' => 'code-1']): void
{
    stubConnectProvider('x', 'app.social.x.callback', $callbackQuery, connectXLogin($id, $scopes));

    Http::fake([config('trypost.platforms.x.api').'/*' => Http::response(['data' => ['id' => $id, 'username' => 'brand', 'name' => 'Brand on X']])]);
}

/**
 * @param  list<string>  $permissions
 */
function fakeFacebookPagesLogin(array $permissions = ['pages_show_list', 'pages_manage_posts']): void
{
    $login = new SocialiteUser;
    $login->map(['id' => 'fb-user', 'name' => 'Owner']);
    $login->setToken('fb-user-token');

    stubConnectProvider('facebook', 'app.social.facebook.callback', ['code' => 'code-1'], $login);

    $graphApi = config('trypost.platforms.facebook.graph_api');

    Http::fake([
        "{$graphApi}/me/permissions*" => Http::response(['data' => Arr::map($permissions, fn (string $permission): array => ['permission' => $permission, 'status' => 'granted'])]),
        "{$graphApi}/me/businesses*" => Http::response(['data' => []]),
        "{$graphApi}/me/accounts*" => Http::response(['data' => [
            ['id' => 'page-1', 'name' => 'Bakery Downtown', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-1'],
            ['id' => 'page-2', 'name' => 'Bakery Uptown', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-2'],
            ['id' => 'page-3', 'name' => 'Bakery Airport', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-3'],
        ]]),
        "{$graphApi}/*" => Http::response(['id' => 'fb-user', 'name' => 'Owner']),
    ]);
}

function fakeBlueskyLogin(string $did = 'did:plc:confirm'): void
{
    $service = config('trypost.platforms.bluesky.default_service');
    Http::fake([
        "{$service}/xrpc/com.atproto.server.createSession" => Http::response([
            'emailConfirmed' => true,
            'did' => $did, 'handle' => 'confirm.bsky.social', 'accessJwt' => 'access', 'refreshJwt' => 'refresh',
        ]),
        "{$service}/xrpc/com.atproto.server.getSession" => Http::response(['did' => $did, 'handle' => 'confirm.bsky.social', 'emailConfirmed' => true]),
        "{$service}/xrpc/app.bsky.actor.getProfile*" => Http::response(['displayName' => 'Confirm Bluesky']),
    ]);
}

function finishBlueskyConnect(mixed $page): void
{
    waitFor($page, '@bluesky-identifier');
    $page->type('@bluesky-identifier', 'confirm.bsky.social')
        ->type('@bluesky-password', 'xxxx-xxxx-xxxx-xxxx')
        ->click('@bluesky-submit');
    waitFor($page, '@connect-finish');

    $page->assertSee('Confirm Bluesky')->click('@connect-finish');
}

/**
 * Why the pending connection stopped, as the confirmation page reads it.
 */
function socialConnectFailure(): ?string
{
    return PendingConnection::current()?->failure();
}

/**
 * Every host name resolves to one public documentation address, so a fetch
 * through SafeHttpFetcher never depends on real DNS. IP literals are still
 * vetted by the guard itself.
 */
function fakePublicDns(string $address = '93.184.216.34'): void
{
    test()->mock(HostResolver::class)->shouldReceive('addresses')->andReturn([$address]);
}

/** @param  array<string, mixed>  $attributes */
function subscribeAccount(Account $account, array $attributes = []): Subscription
{
    return $account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_'.fake()->uuid(),
        'stripe_status' => StripeSubscription::STATUS_ACTIVE,
        'stripe_price' => 'price_123',
        ...$attributes,
    ]);
}

function creditWallet(Wallet $wallet, int $amountMicros): void
{
    WalletLock::run($wallet->id, fn (Wallet $locked): WalletTransaction => app(RecordWalletEntry::class)->execute($locked, TransactionType::TopUp, $amountMicros));
}

function refundWalletCharge(WalletTransaction $charge, int $amountMicros, ChargeOutcome $outcome): WalletTransaction
{
    return WalletLock::run($charge->wallet_id, fn (Wallet $wallet): WalletTransaction => app(RecordWalletEntry::class)->execute($wallet, TransactionType::Refund, $amountMicros, [
        'workspace_id' => $charge->workspace_id,
        'operation' => $charge->operation,
        'unit_price_micros' => $charge->unit_price_micros,
        'chargeable_type' => $charge->chargeable_type,
        'chargeable_id' => $charge->chargeable_id,
        'refunded_transaction_id' => $charge->id,
        'meta' => ['reason' => $outcome->value],
    ]));
}

function fundWalletThroughLedger(Wallet $wallet, int $amountMicros): Wallet
{
    creditWallet($wallet, $amountMicros);

    return $wallet->refresh();
}

function setWalletBalanceThroughLedger(Wallet $wallet, int $balanceMicros): Wallet
{
    WalletLock::run($wallet->id, function (Wallet $locked) use ($balanceMicros): void {
        if ($locked->balance_micros === $balanceMicros) {
            return;
        }

        app(RecordWalletEntry::class)->withoutBalanceCheck($locked, TransactionType::Adjustment, $balanceMicros - $locked->balance_micros);
    });

    return $wallet->refresh();
}

function setSignedInWalletBalance(int $balanceMicros): Wallet
{
    return setWalletBalanceThroughLedger(auth()->user()->account->wallet, $balanceMicros);
}

/**
 * @return list<string>
 */
function walletLedgerFailedChecks(Wallet $wallet): array
{
    return app(VerifyWalletLedger::class)->failedChecks($wallet->fresh());
}

/**
 * @return Collection<int, WalletTransaction>
 */
function walletCharges(): Collection
{
    return WalletTransaction::query()->where('type', TransactionType::Charge)->orderBy('id')->get();
}

/**
 * @return Collection<int, WalletTransaction>
 */
function walletRefunds(): Collection
{
    return WalletTransaction::query()->where('type', TransactionType::Refund)->orderBy('id')->get();
}

function walletRefundedMicros(): int
{
    return (int) walletRefunds()->sum('amount_micros');
}

/**
 * @return Collection<int, HttpClientRequest>
 */
function recordedRequests(string $path): Collection
{
    return Http::recorded(fn (HttpClientRequest $request): bool => Str::contains($request->url(), $path))
        ->map(fn (array $pair): HttpClientRequest => Arr::first($pair))
        ->values();
}

function failPutRequests(mixed $page): void
{
    $page->script(<<<'JS'
        (() => {
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                return open.call(this, method, method.toUpperCase() === 'PUT' ? 'http://127.0.0.1:9/' : url, ...rest);
            };
        })()
    JS);
}

function holdRequests(mixed $page, string $method): void
{
    $page->script(<<<JS
        (() => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            window.__heldRequests = [];
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.__method = method.toUpperCase();
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (...args) {
                if (this.__method === '{$method}') {
                    window.__heldRequests.push(() => send.apply(this, args));
                    return;
                }
                return send.apply(this, args);
            };
        })()
    JS);
}

/**
 * Holds every Inertia partial reload that asks for `$prop` until
 * `releaseHeldRequests()`, and counts in `window.__heldRequestsDone` those
 * that finished once released.
 */
function holdInboxPartialReloads(mixed $page, string $prop): void
{
    $page->script(<<<JS
        (() => {
            const prototype = XMLHttpRequest.prototype;
            const { setRequestHeader, send } = prototype;
            window.__heldRequests = [];
            window.__heldRequestsDone = 0;
            prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data' && String(value).split(',').includes('{$prop}')) this.__held = true;
                return setRequestHeader.call(this, name, value);
            };
            prototype.send = function (...args) {
                if (!this.__held) return send.apply(this, args);
                this.addEventListener('loadend', () => { window.__heldRequestsDone++; });
                window.__heldRequests.push(() => send.apply(this, args));
            };
        })()
    JS);
}

function releaseHeldRequests(mixed $page): void
{
    waitForCondition($page, 'window.__heldRequests.length > 0');

    $page->script('window.__heldRequests.splice(0).forEach((send) => send())');
}

/**
 * Holds the response of one Inertia partial reload for each of `$props` (a prop
 * named twice holds two) until `releaseHeldResponses()` delivers them in that
 * order, in one task.
 *
 * @param  list<string>  $props
 */
function holdInboxReloadResponses(mixed $page, array $props): void
{
    $props = json_encode($props);

    $page->script(<<<JS
        (() => {
            const prototype = XMLHttpRequest.prototype;
            const { setRequestHeader, send } = prototype;
            window.__heldResponses = {$props}.map((prop) => ({ prop, request: null, deliver: null }));
            prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') {
                    const asked = String(value).split(',');
                    const free = window.__heldResponses.find(({ prop, request }) => request === null && asked.includes(prop));
                    if (free) free.request = this;
                }
                return setRequestHeader.call(this, name, value);
            };
            prototype.send = function (...args) {
                const held = window.__heldResponses.find(({ request }) => request === this);
                if (held) {
                    const { onload } = this;
                    this.onload = (event) => { held.deliver = () => onload.call(this, event); };
                }
                return send.apply(this, args);
            };
        })()
    JS);
}

function releaseHeldResponses(mixed $page): void
{
    waitForCondition($page, 'window.__heldResponses.every(({ deliver }) => deliver !== null)');

    $page->script('window.__heldResponses.splice(0).forEach(({ deliver }) => deliver())');
}

function putOnGenericTrial(Account $account): void
{
    $account->subscriptions()->delete();
    $account->forceFill(['trial_ends_at' => now()->addDays(7)])->save();
}

/** @return list<string> */
function mediaDownloadTempFiles(): array
{
    $directory = sys_get_temp_dir();

    return glob("{$directory}/media_*") ?: [];
}

/**
 * The temp folder is shared with the other test processes, whose downloads come and go: only a file that stays was left behind.
 *
 * @param  list<string>  $before
 * @return list<string>
 */
function leftoverMediaDownloads(array $before): array
{
    $leftovers = collect(mediaDownloadTempFiles())->diff($before);

    for ($attempt = 0; $attempt < 50 && $leftovers->isNotEmpty(); $attempt++) {
        usleep(100_000);
        clearstatcache();
        $leftovers = $leftovers->filter(fn (string $path): bool => file_exists($path));
    }

    return $leftovers->values()->all();
}

function microsCorpusPath(): string
{
    $testsPath = __DIR__;

    return "{$testsPath}/fixtures/micros-corpus.json";
}

function microsCorpus(): Collection
{
    return collect((new Filesystem)->json(microsCorpusPath()));
}

/**
 * @param  list<list<mixed>>  $calls
 * @return list<mixed>
 */
function callTypeScript(string $module, string $function, array $calls): array
{
    $node = (new ExecutableFinder)->find('node');

    if (blank($node)) {
        test()->markTestSkipped('node is unavailable');
    }

    $process = new Process([$node, base_path('tests/fixtures/typescript-harness.ts'), resource_path('js')]);
    $process->setInput(collect(['module' => $module, 'function' => $function, 'calls' => $calls])->toJson(JSON_THROW_ON_ERROR))->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

function cancelStripeSubscription(Account $account): void
{
    $account->subscriptions()->update(['stripe_status' => StripeSubscription::STATUS_CANCELED, 'ends_at' => now()->subDay()]);
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $workspaceAttributes
 */
function workspaceOwner(array $attributes = [], array $workspaceAttributes = []): User
{
    $user = User::factory()->create($attributes);
    $workspace = Workspace::factory()->for($user, 'owner')->create([
        'account_id' => $user->account_id,
        ...$workspaceAttributes,
    ]);
    $workspace->members()->attach($user, membershipPivot('admin'));
    $user->switchWorkspace($workspace);

    return $user->fresh();
}

/** @param  array<string, mixed>  $attributes */
function admin(array $attributes = []): User
{
    $admin = User::factory()->create($attributes);
    config()->set('admin.emails', [$admin->email]);

    return $admin;
}

/** @param  array<string, mixed>  $attributes */
function channelPostAt(SocialAccount $channel, CarbonInterface $at, string $state = 'published', array $attributes = []): Post
{
    return Post::factory()->forAccount($channel)->{$state}()->create([
        'published_at' => $at,
        'publication_updated_at' => $at,
        ...$attributes,
    ]);
}

/**
 * Answers Stripe from memory for an account billed as `cus_fake` on
 * `sub_fake`: the subscription with an optional coupon, the customer with an
 * optional card, and no invoices. Reset with ApiRequestor::setHttpClient(null).
 *
 * @param  array<string, mixed>|null  $coupon
 */
function fakeStripeBilling(Account $account, ?array $coupon = null, ?int $discountEndsAt = null, ?string $cardBrand = null, int $paidInvoices = 0, ?string $secondCardBrand = null, bool $customerHasDefault = true, ?string $subscriptionCard = null, bool $customerDefaultIsLink = false, bool $secondCardExpired = false): void
{
    config(['cashier.secret' => 'sk_test_fake']);
    $account->forceFill(['stripe_id' => 'cus_fake'])->save();
    subscribeAccount($account, ['stripe_id' => 'sub_fake']);

    ApiRequestor::setHttpClient(new class($coupon, $discountEndsAt, $cardBrand, $paidInvoices, $secondCardBrand, $customerHasDefault, $subscriptionCard, $customerDefaultIsLink, $secondCardExpired) implements ClientInterface
    {
        public function __construct(private ?array $coupon, private ?int $discountEndsAt, private ?string $cardBrand, private int $paidInvoices, private ?string $secondCardBrand, private bool $customerHasDefault, private ?string $subscriptionCard, private bool $customerDefaultIsLink, private bool $secondCardExpired) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $card = blank($this->cardBrand) ? null : [
                'id' => 'pm_fake',
                'object' => 'payment_method',
                'customer' => 'cus_fake',
                'type' => 'card',
                'card' => ['brand' => $this->cardBrand, 'last4' => '4242', 'exp_month' => 4, 'exp_year' => 2044],
            ];
            $secondCard = blank($this->secondCardBrand) ? null : [
                'id' => 'pm_fake_second',
                'object' => 'payment_method',
                'customer' => 'cus_fake',
                'type' => 'card',
                'card' => ['brand' => $this->secondCardBrand, 'last4' => '5454', 'exp_month' => 5, 'exp_year' => $this->secondCardExpired ? now()->subYear()->year : now()->addYears(5)->year],
            ];

            $body = match (true) {
                str_contains($absUrl, '/v1/subscriptions/') => [
                    'id' => 'sub_fake',
                    'object' => 'subscription',
                    'default_payment_method' => $this->subscriptionCard,
                    'discounts' => blank($this->coupon) ? [] : [[
                        'id' => 'di_fake',
                        'object' => 'discount',
                        'coupon' => ['object' => 'coupon', 'id' => 'FAKE', 'amount_off' => null, ...$this->coupon],
                        'promotion_code' => null,
                        'start' => now()->subDay()->timestamp,
                        'end' => $this->discountEndsAt,
                    ]],
                ],
                str_contains($absUrl, '/v1/customers/cus_fake/payment_methods'), str_contains($absUrl, '/v1/payment_methods') => ['object' => 'list', 'data' => array_values(array_filter([$secondCard, $card])), 'has_more' => false, 'url' => '/v1/payment_methods'],
                str_contains($absUrl, '/v1/customers/') => [
                    'id' => 'cus_fake',
                    'object' => 'customer',
                    'invoice_settings' => ['default_payment_method' => match (true) {
                        $this->customerDefaultIsLink => ['id' => 'pm_link', 'object' => 'payment_method', 'customer' => 'cus_fake', 'type' => 'link'],
                        $this->customerHasDefault => $card,
                        default => null,
                    }],
                ],
                str_contains($absUrl, '/v1/invoices') => $this->invoices($params),
                str_contains($absUrl, '/v1/prices/') => ['id' => 'price_fake', 'object' => 'price', 'currency' => 'usd', 'unit_amount' => null, 'recurring' => null],
                default => ['object' => 'list', 'data' => [], 'has_more' => false, 'url' => '/v1/invoices'],
            };

            return [json_encode($body), 200, []];
        }

        /**
         * @param  array<string, mixed>  $params
         * @return array<string, mixed>
         */
        private function invoices(array $params): array
        {
            $status = data_get($params, 'status') ?? StripeInvoice::STATUS_PAID;
            $numbers = [];

            if ($status === StripeInvoice::STATUS_PAID && $this->paidInvoices > 0) {
                $numbers = range($this->paidInvoices, 1);
            }

            $invoices = collect($numbers)
                ->map(fn (int $number): array => [
                    'id' => sprintf('in_fake_%03d', $number),
                    'object' => 'invoice',
                    'customer' => 'cus_fake',
                    'status' => StripeInvoice::STATUS_PAID,
                    'currency' => 'usd',
                    'total' => 1900,
                    'created' => now()->subMonths($this->paidInvoices - $number)->timestamp,
                    'invoice_pdf' => "https://pay.stripe.com/invoice/in_fake_{$number}/pdf",
                    ...$this->invoiceDiscount($number),
                ]);

            $after = data_get($params, 'starting_after');
            $start = blank($after) ? 0 : $invoices->search(fn (array $invoice): bool => $invoice['id'] === $after) + 1;
            $limit = (int) data_get($params, 'limit', 10);

            return [
                'object' => 'list',
                'data' => $invoices->slice($start, $limit)->values()->all(),
                'has_more' => $invoices->count() > $start + $limit,
                'url' => '/v1/invoices',
            ];
        }

        /**
         * @return array{discounts: list<array<string, mixed>>, total_discount_amounts: list<array{amount: int, discount: string}>}
         */
        private function invoiceDiscount(int $number): array
        {
            if ($number !== 1 || blank($this->coupon)) {
                return ['discounts' => [], 'total_discount_amounts' => []];
            }

            return [
                'discounts' => [[
                    'id' => 'di_fake',
                    'object' => 'discount',
                    'coupon' => ['id' => 'coupon_fake', 'object' => 'coupon', ...$this->coupon],
                ]],
                'total_discount_amounts' => [['amount' => 1800, 'discount' => 'di_fake']],
            ];
        }
    });
}

/**
 * @param  array<string, array{0: int, 1: string, 2?: int}>  $prices
 * @param  list<array<string, mixed>>  $subscriptions
 */
function fakeStripeReads(array $prices = [], array $subscriptions = [], bool $down = false): FakeStripeReadClient
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new FakeStripeReadClient($prices, $subscriptions, $down);
    ApiRequestor::setHttpClient($client);

    return $client;
}

function fakeStripeFxQuote(?float $exchangeRate = 5.4321): FakeStripeFxQuoteClient
{
    config(['cashier.secret' => 'sk_test_fake']);

    $quote = new FakeStripeFxQuoteClient($exchangeRate, fakeStripeClientSetBefore());
    ApiRequestor::setHttpClient($quote);

    return $quote;
}

function fakeStripeClientSetBefore(): ?ClientInterface
{
    $client = ApiRequestor::httpClient();

    if ($client instanceof CurlClient) {
        return null;
    }

    return $client;
}

/**
 * @return Collection<int, array{method: string, params: array<string, mixed>, headers: array<string, string>}>
 */
function stripeFxQuoteRequests(): Collection
{
    $client = ApiRequestor::httpClient();

    if (! $client instanceof FakeStripeFxQuoteClient) {
        return collect();
    }

    return collect($client->requests);
}

/**
 * @return Collection<int, string>
 */
function lockingSelectsOn(string $table): Collection
{
    $lockingSelects = collect();

    DB::listen(function (QueryExecuted $query) use ($table, $lockingSelects): void {
        $sql = Str::lower($query->sql);

        if (Str::startsWith($sql, 'select') && Str::contains($sql, $table) && Str::contains($sql, 'for update')) {
            $lockingSelects->push($sql);
        }
    });

    return $lockingSelects;
}

function scheduledEvent(string $command): ?Event
{
    return scheduledEvents($command)->first();
}

/**
 * @return Collection<int, Event>
 */
function scheduledEvents(string $command): Collection
{
    return collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => Str::contains((string) $event->command, $command))
        ->values();
}

function sendStripeWebhook(string $type, array $object): void
{
    $eventId = fake()->uuid();

    event(new WebhookReceived(['id' => "evt_{$eventId}", 'type' => $type, 'data' => ['object' => $object]]));
}

function analyticsPublicationFor(SocialAccount $channel, array $attributes = []): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => $channel->platform,
        'network' => $channel->platform->network(),
        'platform_user_id' => $channel->platform_user_id,
        'provider_published_at' => now('UTC')->subHours(3),
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function imageMedia(string $id, ?string $altText = null): array
{
    $image = [
        'id' => $id,
        'path' => "media/photos/{$id}.jpg",
        'url' => "https://example.com/media/photos/{$id}.jpg",
        'mime_type' => 'image/jpeg',
        'original_filename' => "{$id}.jpg",
    ];

    if (filled($altText)) {
        $image['meta'] = ['alt_text' => $altText];
    }

    return $image;
}

/**
 * Turns PostHog on for the test, as on an install with an API key.
 */
function enablePostHog(): void
{
    config(['services.posthog.enabled' => true, 'services.posthog.api_key' => 'phc_test_key']);
}

/**
 * Make dispatching the given job throw, as when the queue is down, while every
 * other job dispatches as usual. `$when` narrows the failure to the jobs it
 * accepts.
 *
 * @param  class-string  $jobClass
 * @param  (Closure(object): bool)|null  $when
 */
function failDispatchOf(string $jobClass, ?Closure $when = null): void
{
    $dispatcher = Bus::getFacadeRoot();
    $bus = Mockery::mock($dispatcher);
    $bus->shouldReceive('dispatch')
        ->with(Mockery::on(fn (mixed $job): bool => $job instanceof $jobClass && ($when === null || $when($job))))
        ->andThrow(new RuntimeException('Queue is down.'));
    $bus->shouldReceive('dispatch')->andReturnUsing(fn (mixed $job, mixed $handler = null): mixed => $dispatcher->dispatch($job, $handler));

    Bus::swap($bus);
}

/**
 * Insert an OAuth client suitable for MCP connection tests.
 */
function mcpOauthClient(string $name = 'My Agent'): string
{
    $id = (string) Str::uuid();

    DB::table('oauth_clients')->insert([
        'id' => $id,
        'name' => $name,
        'secret' => null,
        'provider' => null,
        'redirect_uris' => '[]',
        'grant_types' => json_encode(['authorization_code', 'refresh_token']),
        'revoked' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/**
 * @return array<string, string>
 */
function oauthAuthorizeQuery(
    string $clientId,
    string $redirectUri = 'https://client.example/callback',
    string $prompt = 'consent',
): array {
    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    return [
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'test-state',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'prompt' => $prompt,
    ];
}

/**
 * Create an active OAuth access token for MCP connection tests.
 *
 * @param  list<string>  $scopes
 */
function mcpAccessToken(
    User $user,
    string $clientId,
    ?Workspace $workspace = null,
    array $scopes = ['mcp:use'],
): AccessToken {
    $token = new AccessToken;
    $token->forceFill([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $clientId,
        'workspace_id' => $workspace?->id,
        'name' => 'MCP',
        'scopes' => $scopes,
        'revoked' => false,
        'expires_at' => now()->addYear(),
    ])->save();

    return $token->refresh();
}

function setInboxNetworksEnabled(bool $isEnabled): void
{
    config()->set('trypost.inbox.networks', array_map(
        fn (array $tabs): array => array_map(fn (): bool => $isEnabled, $tabs),
        config()->array('trypost.inbox.networks'),
    ));
}

/**
 * Pennant stores the value it resolves and reads the stored one before a new
 * definition, and creating a channel already reads the flag, so the stored
 * values are purged with the definition.
 */
function removeAppAccess(Account $account): void
{
    config()->set('trypost.self_hosted', false);
    $account->subscriptions()->delete();
    useInboxFeatureClass();
    $account->features()->activate(Inbox::class);
    Feature::flushCache();
}

function defineInboxFlag(bool $active): void
{
    Feature::define('inbox', $active);
    Feature::purge('inbox');
}

/**
 * Tests define the flag as always active, which skips the feature class; this
 * puts the class back, so its install rule (no inbox network, no Inbox) applies.
 */
function useInboxFeatureClass(): void
{
    Feature::define(Inbox::class);
    Feature::purge('inbox');
}

function enableInboxOnlyFor(Platform $platform, InboxTab ...$tabs): void
{
    setInboxNetworksEnabled(false);

    foreach (array_keys(config()->array("trypost.inbox.networks.{$platform->value}")) as $tab) {
        config()->set("trypost.inbox.networks.{$platform->value}.{$tab}", blank($tabs) || in_array(InboxTab::from($tab), $tabs, true));
    }
}

/**
 * Connects an AI to the user's current workspace, as connecting one through
 * MCP does, so the in-app invitation to connect one (`McpPromptTour`) is not
 * shown. A browser test whose page should not carry the card calls it.
 */
function connectAiTo(User $user): void
{
    mcpAccessToken($user, mcpOauthClient('Claude'), $user->currentWorkspace);
}

/**
 * Issue a Passport token, attach it to a dedicated MCP OAuth client, and bind
 * it to a workspace — the post-#222 shape used by middleware / MCP endpoint tests.
 *
 * @param  list<string>  $scopes
 * @return array{token: AccessToken, plain_token: string}
 */
function mcpBearerToken(User $user, Workspace $workspace, array $scopes = ['mcp:use'], string $clientName = 'My Agent'): array
{
    $result = $user->createToken('MCP', $scopes);
    $token = AccessToken::query()->findOrFail($result->token->id);

    // Reassign to a dedicated MCP client so we never mutate Passport's shared
    // personal-access client (which would poison PAT fixtures in the same run).
    $token->forceFill([
        'client_id' => mcpOauthClient($clientName),
        'workspace_id' => $workspace->id,
    ])->saveQuietly();

    return [
        'token' => $token->refresh(),
        'plain_token' => $result->accessToken,
    ];
}

/**
 * Move a member onto a shared account (stranded-member / invitee fixture).
 *
 * @return array{
 *     owner: User,
 *     member: User,
 *     shared_workspaces: list<Workspace>
 * }
 */
function strandedMemberOnSharedAccount(
    int $sharedWorkspaces = 0,
    bool $attachMember = true,
    bool $attachMemberToAll = true,
    bool $setMemberCurrent = false,
    ?User $owner = null,
    ?string $memberEmail = null,
): array {
    $owner ??= User::factory()->create();
    $member = User::factory()->create(array_filter([
        'email' => $memberEmail,
    ]));

    // Closed-account model: the member's empty signup shell is gone after
    // accepting the invite, so drop it here to match the real state.
    $member->account?->delete();

    $shared = [];

    for ($i = 0; $i < $sharedWorkspaces; $i++) {
        $workspace = Workspace::factory()->create([
            'account_id' => $owner->account_id,
            'user_id' => $owner->id,
        ]);

        $workspace->members()->syncWithoutDetaching([
            $owner->id => membershipPivot('admin'),
        ]);

        if ($attachMember && ($attachMemberToAll || $i === 0)) {
            $workspace->members()->attach($member->id, membershipPivot('member'));
        }

        $shared[] = $workspace;
    }

    $member->update([
        'account_id' => $owner->account_id,
        'current_workspace_id' => ($setMemberCurrent && $shared !== [])
            ? $shared[0]->id
            : null,
    ]);

    return [
        'owner' => $owner->fresh(),
        'member' => $member->fresh(),
        'shared_workspaces' => $shared,
    ];
}

/**
 * A workspace reachable both through a REST API token and as the MCP actor,
 * for tests that run one scenario through both surfaces.
 *
 * @return array{user: User, workspace: Workspace, token: string}
 */
function parityContext(): array
{
    $result = createApiTestToken();

    return [
        'user' => $result['user']->fresh(),
        'workspace' => $result['workspace'],
        'token' => $result['plain_token'],
    ];
}

/**
 * A post on a channel of a poll's network (X, Mastodon or Threads), owned by a
 * signed-in member, for the composer's browser tests. Every request to a
 * network answers empty.
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $accountAttributes
 * @param  array<string, mixed>  $userAttributes
 */
function seedPollComposerPost(ContentType $type, array $attributes = [], array $accountAttributes = [], array $userAttributes = []): Post
{
    Http::fake(['*' => Http::response([], 200)]);

    $user = User::factory()->create($userAttributes);
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    connectAiTo($user);

    $account = SocialAccount::factory()->{$type->platform()->value}()->create([
        'workspace_id' => $workspace->id,
        'username' => 'trypostit',
        'token_expires_at' => now()->addDays(20),
        ...$accountAttributes,
    ]);

    $post = Post::factory()->forAccount($account, $type)->create([
        'user_id' => $user->id,
        'content' => 'Which network brings you the most customers?',
        ...$attributes,
    ]);

    test()->actingAs($user);

    return $post;
}

/**
 * Opens a post in the composer, once its network's Poll type can be picked.
 */
function openPollComposer(Post $post): mixed
{
    $pollType = Poll::for($post->platform)::contentType()->value;
    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-type-{$post->social_account_id}-{$pollType}");

    return $page;
}

/**
 * A draft of a poll's network (X, Mastodon or Threads) in the parity
 * context's workspace, asking 'Tabs or spaces?'.
 *
 * @param  array<string, mixed>  $meta
 * @param  array<string, mixed>  $accountMeta
 */
function pollParityPost(ContentType $type, array $meta = [], array $accountMeta = []): Post
{
    $account = SocialAccount::factory()->{$type->platform()->value}()->create(['workspace_id' => test()->workspace->id, 'meta' => $accountMeta]);

    return Post::factory()->forAccount($account, $type)->create([
        'user_id' => test()->user->id,
        'content' => 'Tabs or spaces?',
        'status' => PostStatus::Draft,
        'media' => [],
        'meta' => [...requiredPublishMeta($type->platform()), ...$meta],
    ]);
}

/**
 * @return array<string, string>
 */
function requiredPublishMeta(Platform $platform): array
{
    if ($platform === Platform::Mastodon) {
        return ['visibility' => 'public'];
    }

    return [];
}

/**
 * Sends the same post update through one surface: the web composer, the REST
 * API or the MCP tool, and returns that surface's own response, which is why
 * the return type is a union.
 *
 * @param  array<string, mixed>  $changes
 */
function pollParityUpdate(string $surface, Post $post, array $changes): TestResponse|McpTestResponse
{
    $payload = [
        'content' => $post->content,
        'content_type' => $post->content_type->value,
        'status' => PostStatus::Draft->value,
        ...$changes,
    ];

    return match ($surface) {
        'web' => test()->actingAs(test()->user)->putJson(route('app.posts.update', $post), ['media' => [], ...$payload]),
        'api' => test()->withHeaders(parityApi(test()->token))->putJson(route('api.posts.update', $post), $payload),
        'mcp' => TryPostServer::actingAs(test()->user)->tool(UpdatePostTool::class, ['post_id' => $post->id, ...$payload]),
    };
}

/**
 * @return array<string, string>
 */
function parityApi(string $token): array
{
    return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
}

/**
 * The structured content an MCP list tool returns for the same page as a paginated API list response.
 *
 * @return array<string, mixed>
 */
function parityMcpPage(string $key, TestResponse $api): array
{
    return [
        $key => $api->json('data'),
        'total' => $api->json('meta.total'),
        'per_page' => $api->json('meta.per_page'),
        'current_page' => $api->json('meta.current_page'),
        'last_page' => $api->json('meta.last_page'),
    ];
}

/**
 * Wait until the Inter web font is loaded, so layout assertions measure the
 * font users see instead of whichever fallback the operating system has.
 */
function waitForWebFonts(mixed $page): void
{
    $page->script(<<<'JS'
        (async () => {
            const interFaces = () => [...document.fonts].filter((face) => face.family.replaceAll('"', '') === 'Inter');
            for (let attempt = 0; attempt < 100 && interFaces().length === 0; attempt++) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            await Promise.all(interFaces().map((face) => face.load().catch(() => null)));
            await document.fonts.ready;
        })();
    JS);
}

/**
 * Wait until a JavaScript expression is true in the page, for up to 30
 * seconds (longer for a slow import or a fallback that polls the server),
 * and fail the test when it never is: every wait is also an assertion.
 * Assertions do not wait for the SPA to paint, and a blocking sleep() would
 * starve the server that serves the page, so the page polls.
 */
function waitForCondition(mixed $page, string $condition, int $seconds = 30): void
{
    $attempts = $seconds * 20;

    $met = $page->script(<<<JS
        (async () => {
            for (let i = 0; i < {$attempts}; i++) {
                if ({$condition}) return true;
                await new Promise((resolve) => setTimeout(resolve, 50));
            }

            return false;
        })();
    JS);

    expect($met)->toBeTrue("Waited {$seconds}s for: {$condition}");
}

/**
 * Wait until a condition the test reads on the server (a row in the database)
 * holds, letting the page's own requests land between tries, and fail the
 * test when it never does.
 */
function waitForDatabase(mixed $page, Closure $condition): void
{
    for ($attempt = 0; $attempt < 50 && ! $condition(); $attempt++) {
        $page->script('new Promise((resolve) => setTimeout(resolve, 100))');
    }

    expect($condition())->toBeTrue('Waited 5s for a condition on the server.');
}

/**
 * Wait until the page's URL carries this query parameter value.
 */
function waitForQueryParameter(mixed $page, string $name, string $value): void
{
    $name = json_encode($name);
    $value = json_encode($value);

    waitForCondition($page, "new URLSearchParams(location.search).get({$name}) === {$value}");
}

/**
 * The selector as a JavaScript string, with `@name` standing for
 * `[data-testid="name"]` as in `$page->click('@name')`, anywhere in it:
 * `@channel-settings-rows [role="combobox"]`.
 */
function jsSelector(string $selector): string
{
    return json_encode(preg_replace('/@([\w-]+)/', '[data-testid="$1"]', $selector));
}

/**
 * Wait until the note editor matching the selector shows that text, trimmed.
 * The editor is a contenteditable, so it has no value to assert. When it never
 * does, the failure says what the editor shows instead and where the focus is.
 */
function waitForEditorText(mixed $page, string $selector, string $text): void
{
    $expected = json_encode($text, JSON_THROW_ON_ERROR);
    $element = 'document.querySelector('.jsSelector($selector).')';

    $result = $page->script(<<<JS
        (async () => {
            const read = () => {$element}?.innerText.trim() ?? null;

            for (let i = 0; i < 600; i++) {
                if (read() === {$expected}) return { met: true };
                await new Promise((resolve) => setTimeout(resolve, 50));
            }

            const focused = document.activeElement;

            return { met: false, shown: read(), focus: focused?.dataset?.testid ?? focused?.tagName ?? null };
        })();
    JS);

    $shown = json_encode(data_get($result, 'shown'), JSON_UNESCAPED_UNICODE);
    $focus = json_encode(data_get($result, 'focus'));

    expect(data_get($result, 'met'))->toBeTrue("Waited 30s for {$selector} to show {$expected}; it shows {$shown}, with the focus on {$focus}.");
}

/**
 * Wait until an element matching the selector exists and the expression,
 * written about `element`, is true: "element.getAttribute('aria-checked') === 'true'".
 */
function waitForState(mixed $page, string $selector, string $expression, int $seconds = 30): void
{
    $selector = jsSelector($selector);

    waitForCondition($page, "((element) => element && ({$expression}))(document.querySelector({$selector}))", $seconds);
}

/**
 * Wait until the elements matching the selector have kept the same text and
 * place for half a second, so a measure is not taken halfway through an
 * animation or a resize.
 */
function waitForStill(mixed $page, string $selector): void
{
    $selector = jsSelector($selector);
    $page->script('delete window.__still');

    waitForCondition($page, <<<JS
        ((elements) => {
            const now = JSON.stringify(elements.map((element) => {
                const { left, top, width } = element.getBoundingClientRect();

                return [element.textContent, left, top, width].map(String);
            }));

            if (elements.length === 0 || window.__still?.value !== now) {
                window.__still = { value: now, since: performance.now() };

                return false;
            }

            return performance.now() - window.__still.since > 500;
        })([...document.querySelectorAll({$selector})])
    JS);
}

/**
 * The labels a chart axis prints, in page order, once they stop moving.
 *
 * @return Collection<int, array{label: string, left: float, right: float, clipped: bool}>
 */
function chartAxisLabels(mixed $page, string $ticks): Collection
{
    $labels = "{$ticks} text";
    waitFor($page, $labels);
    waitForWebFonts($page);
    waitForStill($page, $labels);

    return collect(elementsMap($page, $labels, <<<'JS'
        (() => {
            const box = element.getBoundingClientRect();
            const chart = element.ownerSVGElement.getBoundingClientRect();

            return { label: element.textContent, left: box.left, right: box.right, clipped: box.left < chart.left - 1 || box.right > chart.right + 1 || box.bottom > chart.bottom + 1 };
        })()
    JS))->filter(fn (array $label): bool => filled(data_get($label, 'label')))->sortBy('left')->values();
}

/**
 * The dates under a chart, after checking that none overlaps another or is cut off.
 *
 * @return Collection<int, string>
 */
function expectReadableDates(mixed $page, string $chart): Collection
{
    $dates = chartAxisLabels($page, "{$chart} @chart-x-tick");
    $overlapping = $dates->sliding(2)->filter(fn (Collection $pair): bool => data_get($pair->first(), 'right') > data_get($pair->last(), 'left'));

    expect($overlapping->all())->toBe([])
        ->and($dates->where('clipped', true)->all())->toBe([]);

    return $dates->pluck('label');
}

/**
 * Keeps the element matching the selector as `window.__remembered[$name]`, so
 * a later wait can tell whether the page still shows that same element
 * (`element === window.__remembered.<name>`) or replaced it.
 */
function rememberElement(mixed $page, string $selector, string $name): void
{
    waitFor($page, $selector);

    $selector = jsSelector($selector);
    $name = json_encode($name);

    $page->script("(() => { window.__remembered = { ...window.__remembered, [{$name}]: document.querySelector({$selector}) }; })()");
}

/**
 * Presses the pointer down on the element matching the selector, the start of
 * a click: an open modal layer takes the pointer events of the page around
 * it, so a real click cannot reach that element, while the layer still hears
 * the press as one outside it.
 */
function pointerDownOn(mixed $page, string $selector): void
{
    waitFor($page, $selector);

    $selector = jsSelector($selector);

    $page->script("document.querySelector({$selector}).dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))");
}

/**
 * Wait until an element matching the selector is mounted and laid out.
 */
function waitFor(mixed $page, string $selector, int $seconds = 30): void
{
    waitForState($page, $selector, 'element.getBoundingClientRect().height > 0', $seconds);
}

/**
 * Wait until the element matching the selector is open (its `data-state`,
 * `open` by default) and has finished animating in, so a click or a
 * measurement lands where the user would see it.
 */
function waitForOpen(mixed $page, string $selector, string $state = 'open'): void
{
    $state = json_encode($state);

    waitForState($page, $selector, "element.getAttribute('data-state') === {$state} && element.getAnimations().every((animation) => animation.playState !== 'running')");
}

/**
 * Wait until no element matches the selector.
 */
function waitForGone(mixed $page, string $selector, int $seconds = 30): void
{
    $selector = jsSelector($selector);

    waitForCondition($page, "!document.querySelector({$selector})", $seconds);
}

/**
 * Wait until any element matching the selector contains the text.
 */
function waitForText(mixed $page, string $selector, string $text): void
{
    $selector = jsSelector($selector);
    $text = json_encode($text);

    waitForCondition($page, "[...document.querySelectorAll({$selector})].some((element) => element.textContent.includes({$text}))");
}

/**
 * Wait until the number of elements matching the selector compares to the
 * count: exactly (`===`, the default) or with another operator (`>=`, `>`).
 */
function waitForCount(mixed $page, string $selector, int $count, string $operator = '==='): void
{
    $selector = jsSelector($selector);

    waitForCondition($page, "document.querySelectorAll({$selector}).length {$operator} {$count}");
}

/**
 * Wait until exactly that many elements matching the selector make the
 * expression, written about `element`, true: "element.complete".
 */
function waitForCountWhere(mixed $page, string $selector, string $expression, int $count): void
{
    $selector = jsSelector($selector);

    waitForCondition($page, "[...document.querySelectorAll({$selector})].filter((element) => {$expression}).length === {$count}");
}

/**
 * Wait until one element is gone or another is shown, whichever happens
 * first, so the assertion after it fails at once on the other outcome
 * instead of waiting out the timeout.
 */
function waitForGoneOrShown(mixed $page, string $gone, string $shown): void
{
    $gone = jsSelector($gone);
    $shown = jsSelector($shown);

    waitForCondition($page, "!document.querySelector({$gone}) || document.querySelector({$shown})");
}

/**
 * Wait until the page is at this path.
 */
function waitForPath(mixed $page, string $path): void
{
    $path = json_encode($path);

    waitForCondition($page, "location.pathname === {$path}");
}

/**
 * The JS expression that reads one item of a user's browser storage
 * (`trypost:<user id>`, see `resources/js/lib/app/browserStorage.ts`): from `user`,
 * or from one workspace's block when `$workspaceId` is given.
 */
function browserStorageItemJs(User $user, string $item, ?string $workspaceId = null): string
{
    $scope = filled($workspaceId) ? "workspaces?.['{$workspaceId}']" : 'user';

    return "JSON.parse(localStorage.getItem('trypost:{$user->id}') ?? 'null')?.{$scope}?.['{$item}'] ?? null";
}

function browserStorageItem(mixed $page, User $user, string $item, ?string $workspaceId = null): mixed
{
    return $page->script(browserStorageItemJs($user, $item, $workspaceId));
}

/**
 * The whole value of a user's browser storage key (`trypost:<user id>`), as
 * the page keeps it, or null when it holds none or no JSON.
 */
function browserStorage(mixed $page, User $user): mixed
{
    $key = json_encode("trypost:{$user->id}");

    return $page->script("(() => { try { return JSON.parse(localStorage.getItem({$key})); } catch { return null; } })()");
}

/**
 * Every key the page keeps in its localStorage.
 *
 * @return list<string>
 */
function localStorageKeys(mixed $page): array
{
    return $page->script('Object.keys(localStorage)');
}

/**
 * Writes a raw text as a user's browser storage value, for the values the app
 * must read past (not JSON, another version, a wrong shape); a well-formed
 * item goes through `setBrowserStorageItem()`.
 */
function setRawBrowserStorage(mixed $page, User $user, string $raw): void
{
    $key = json_encode("trypost:{$user->id}");
    $raw = json_encode($raw);

    $page->script("localStorage.setItem({$key}, {$raw})");
}

/**
 * Makes the page's browser refuse its storage from now on, as a private
 * window or blocked site data does, and fails when it still allows it.
 */
function refuseBrowserStorage(mixed $page): void
{
    $page->script(<<<'JS'
        (() => {
            const refuse = () => { throw new DOMException('denied', 'SecurityError'); };
            Storage.prototype.getItem = refuse;
            Storage.prototype.setItem = refuse;
        })()
    JS);

    expect($page->script("(() => { try { localStorage.getItem('x'); return 'allowed'; } catch { return 'refused'; } })()"))->toBe('refused');
}

/**
 * The value of an expression about `element` for every element matching the
 * selector, in page order.
 *
 * @return list<mixed>
 */
function elementsMap(mixed $page, string $selector, string $expression): array
{
    $selector = jsSelector($selector);

    return $page->script("[...document.querySelectorAll({$selector})].map((element) => ({$expression}))");
}

/**
 * Picks a channel in the composer's channel menu, opening the menu first
 * unless it is already open (it stays open after a pick).
 */
function pickComposerAccount(mixed $page, SocialAccount $account): void
{
    waitFor($page, '@composer-add-account');

    if (elementsMap($page, '@composer-add-account', "element.getAttribute('data-state')") !== ['open']) {
        $page->click('@composer-add-account');
    }

    waitFor($page, "@composer-account-option-{$account->id}");
    $page->click("@composer-account-option-{$account->id}");
}

/**
 * Changes the element the selector matches the way the browser or the user
 * would (scrolling it, resizing what holds it), with `element` in scope.
 */
function onElement(mixed $page, string $selector, string $statement): void
{
    $selector = jsSelector($selector);

    $page->script("((element) => { {$statement}; })(document.querySelector({$selector}))");
}

/**
 * Lets the page run for a while without waiting on anything, to show that
 * something stays as it is (a dialog left open across polls). Never a
 * PHP `sleep()`, which would stop the page's own requests.
 */
function letPageRun(mixed $page, int $milliseconds): void
{
    $page->script("new Promise((resolve) => setTimeout(resolve, {$milliseconds}))");
}

/**
 * Keeps, from now on, the fewest and the most elements that ever matched the
 * selector as `window.__watched[$name]`, so a test can tell that a list never
 * started over, or that a spinner showed, even when it is gone again by the
 * time the test looks.
 */
function watchMatches(mixed $page, string $selector, string $name): void
{
    $selector = jsSelector($selector);
    $name = json_encode($name);

    $page->script("(() => { const count = () => document.querySelectorAll({$selector}).length; const seen = { fewest: count(), most: count() }; window.__watched = { ...window.__watched, [{$name}]: seen }; new MutationObserver(() => { seen.fewest = Math.min(seen.fewest, count()); seen.most = Math.max(seen.most, count()); }).observe(document.body, { childList: true, subtree: true }); })()");
}

/**
 * The fewest and the most elements that matched since `watchMatches()`.
 *
 * @return array{fewest: int, most: int}
 */
function watchedMatches(mixed $page, string $name): array
{
    $name = json_encode($name);

    return $page->script("window.__watched[{$name}]");
}

/**
 * Wait until the expression, written about `seen` (the `fewest` and the
 * `most` elements that matched since `watchMatches()`), is true.
 */
function waitForWatched(mixed $page, string $name, string $expression): void
{
    $name = json_encode($name);

    waitForCondition($page, "((seen) => seen && ({$expression}))(window.__watched?.[{$name}])");
}

/**
 * Records, from now on, whether the expression about `element` (the element
 * matching the selector) ever held, as `window.__statesSeen[$name]`, so a test
 * can tell that a state showed even when it is gone by the time it looks.
 */
function watchState(mixed $page, string $selector, string $expression, string $name): void
{
    waitFor($page, $selector);

    $selector = jsSelector($selector);
    $name = json_encode($name);

    $page->script("(() => { const element = document.querySelector({$selector}); window.__statesSeen = { ...window.__statesSeen, [{$name}]: false }; new MutationObserver(() => { if ({$expression}) { window.__statesSeen[{$name}] = true; } }).observe(element, { attributes: true }); })()");
}

/**
 * Wait until the state watched by `watchState()` has held at least once.
 */
function waitForStateSeen(mixed $page, string $name): void
{
    $name = json_encode($name);

    waitForCondition($page, "window.__statesSeen?.[{$name}] === true");
}

/**
 * Fires a click on the element matching the selector without moving the
 * pointer there, for an element an open modal layer keeps out of the
 * pointer's reach (a click through `$page->click()` would never land).
 */
function clickWithoutPointer(mixed $page, string $selector): void
{
    waitFor($page, $selector);

    $selector = jsSelector($selector);

    $page->script("document.querySelector({$selector}).click()");
}

/**
 * Reloads props the page itself never reloads (a server change landing mid-save), through the mounted app's Inertia router.
 *
 * @param  list<string>  $only
 */
function reloadInertiaProps(mixed $page, array $only): void
{
    $props = json_encode($only);

    $page->script("(() => { window.__propsReloaded = false; document.getElementById('app').__vue_app__.config.globalProperties.\$inertia.reload({ only: {$props}, onFinish: () => { window.__propsReloaded = true; } }); })()");
    waitForCondition($page, 'window.__propsReloaded === true');
}

/**
 * Plays a broadcast on the page as if Reverb delivered it: the event reaches
 * the `useEcho` listeners of that private channel through the Pusher client
 * Echo connects with (pusher-js keeps every client in `Pusher.instances`).
 * Browser tests broadcast with the null driver, so a server event never
 * arrives on its own. `$channel` is the name the app listens on
 * (`workspace.{id}`), `$event` the event's `broadcastAs()` name.
 *
 * @param  array<string, mixed>  $payload
 */
function broadcastToPage(mixed $page, string $channel, string $event, array $payload): void
{
    $name = json_encode("private-{$channel}");
    $eventName = json_encode($event);
    $data = json_encode($payload);

    waitForCondition($page, "Boolean(window.Pusher.instances[0]?.channel({$name}))");
    $page->script("window.Pusher.instances[0].channel({$name}).emit({$eventName}, {$data})");
}

/**
 * Plays the page's socket dropping and connecting again on the Pusher client
 * Echo connects with, which Echo reports to `useConnectionStatus()`
 * listeners. Each change is its own script, so the page sees the drop
 * before the reconnection.
 */
function reconnectPageSocket(mixed $page): void
{
    foreach (['disconnected', 'connected'] as $state) {
        $page->script("const connection = window.Pusher.instances[0].connection; connection.state = '{$state}'; connection.emit('state_change', { current: '{$state}' });");
        waitForCondition($page, "window.Pusher.instances[0].connection.state === '{$state}'");
    }
}

/**
 * Tells the page that the user's browser storage changed in another tab, as
 * the browser does with a `storage` event: seed the change with
 * `setBrowserStorageItem()` first.
 */
function announceBrowserStorageFromAnotherTab(mixed $page, User $user): void
{
    $key = json_encode("trypost:{$user->id}");

    $page->script("window.dispatchEvent(new StorageEvent('storage', { key: {$key}, newValue: localStorage.getItem({$key}) }))");
}

/**
 * Saves one item of a user's browser storage the way the app does, keeping
 * every other item.
 */
function setBrowserStorageItem(mixed $page, User $user, string $item, mixed $value, ?string $workspaceId = null): void
{
    $key = json_encode("trypost:{$user->id}");
    $name = json_encode($item);
    $json = json_encode($value);
    $workspace = json_encode(filled($workspaceId) ? $workspaceId : null);

    $page->script(<<<JS
        (() => {
            const storage = JSON.parse(localStorage.getItem({$key}) ?? 'null') ?? { version: 1, user: {}, workspaces: {} };
            const workspaceId = {$workspace};

            if (workspaceId === null) {
                storage.user[{$name}] = {$json};
            } else {
                storage.workspaces[workspaceId] = { ...storage.workspaces[workspaceId], [{$name}]: {$json} };
            }

            localStorage.setItem({$key}, JSON.stringify(storage));
        })()
    JS);
}

/**
 * Records what every canvas on the page draws from now on: each text with
 * its direction, place, width, alignment and font (`window.__drawn`), each image's address
 * (`window.__images`) and how many patterns it fills with (`window.__patterns`,
 * the share card's hatch for a previous period). A canvas cannot be read back
 * as text, so a test of a painted card reads these instead.
 */
function recordCanvasDrawing(mixed $page): void
{
    $page->script(<<<'JS'
        (() => {
            if (window.__drawn) {
                return;
            }

            window.__drawn = [];
            window.__images = [];
            window.__patterns = 0;
            window.__paths = [];
            const NativePath2D = window.Path2D;
            window.Path2D = class extends NativePath2D {
                constructor(path) {
                    super(path);

                    if (typeof path === 'string') {
                        window.__paths.push(path);
                    }
                }
            };
            const createPattern = CanvasRenderingContext2D.prototype.createPattern;
            const fillText = CanvasRenderingContext2D.prototype.fillText;
            const drawImage = CanvasRenderingContext2D.prototype.drawImage;
            CanvasRenderingContext2D.prototype.fillText = function (text, ...rest) {
                window.__drawn.push({ text: String(text), direction: this.direction, x: rest[0], y: rest[1], width: this.measureText(String(text)).width, align: this.textAlign, font: this.font });

                return fillText.call(this, text, ...rest);
            };
            CanvasRenderingContext2D.prototype.createPattern = function (...args) {
                window.__patterns += 1;

                return createPattern.apply(this, args);
            };
            CanvasRenderingContext2D.prototype.drawImage = function (image, ...rest) {
                window.__images.push(image.src ?? '');

                return drawImage.call(this, image, ...rest);
            };
        })();
    JS);
}

/**
 * Loads a config file again with the given environment, the way the framework
 * reads it at boot and when it builds the config cache, then puts every
 * variable back as it was.
 *
 * @param  array<string, string>  $environment
 * @return array<string, mixed>
 */
function configWith(string $file, array $environment): array
{
    $previous = collect($environment)->map(fn (string $value, string $key): array => [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null]);

    foreach ($environment as $key => $value) {
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    try {
        return require config_path("{$file}.php");
    } finally {
        foreach ($previous as $key => [$env, $envArray, $server]) {
            putenv($env === false ? $key : "{$key}={$env}");

            if ($envArray === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $envArray;
            }

            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }
        }
    }
}

/**
 * Puts a feature behind scopes on a network for a test: its `permissions`
 * entry (with optional copy keys), and those scopes added to the scopes the
 * network's connect asks for, so the feature is on and only the channel's
 * grant decides (`ChannelPermissions`).
 *
 * @param  list<string>  $scopes
 * @param  array{message?: string, member_message?: string}  $copy
 */
function gateFeature(Platform $platform, GatedFeature $feature, array $scopes, array $copy = []): void
{
    config([
        "trypost.platforms.{$platform->value}.permissions.{$feature->value}" => ['scopes' => $scopes, ...$copy],
        "trypost.platforms.{$platform->value}.scopes" => [...ChannelPermissions::requestedScopes($platform), ...$scopes],
    ]);
}

/**
 * Runs the copy of every inbox file still waiting, as the queued
 * StoreInboxMediaJob would (it is faked in every feature test).
 */
function storeAllInboxMedia(): void
{
    InboxMessage::query()->get()->each(fn (InboxMessage $message): bool => StoreInboxMedia::execute($message, true, ImportRemoteMedia::timeoutSeconds()));
    InboxConversation::query()->get()->each(fn (InboxConversation $conversation): bool => StoreInboxMedia::execute($conversation, true, ImportRemoteMedia::timeoutSeconds()));
}

/**
 * The inbox tests' fixed day: the 16th of last month, read once from the clock
 * so a test that travels in time keeps the same day.
 */
function inboxDay(int $days = 0): CarbonImmutable
{
    static $anchor = null;

    $anchor ??= CarbonImmutable::now('UTC')->subMonthNoOverflow()->startOfMonth()->addDays(15);

    return $anchor->addDays($days);
}

/**
 * @param  array<string, mixed>  $query
 */
function inboxFilters(array $query = []): InboxFilters
{
    return new InboxFilters(
        channels: ChannelSelection::requested((array) data_get($query, 'channels', [])),
        status: StatusFilter::tryFrom((string) data_get($query, 'status')) ?? StatusFilter::DEFAULT,
        sort: Sort::tryFrom((string) data_get($query, 'sort')) ?? Sort::DEFAULT,
        range: InboxDateRange::tryFrom((string) data_get($query, 'range')) ?? InboxDateRange::DEFAULT,
        tab: InboxTab::tryFrom((string) data_get($query, 'tab')) ?? InboxTab::DEFAULT,
        posts: PostsFilter::tryFrom((string) data_get($query, 'posts')) ?? PostsFilter::DEFAULT,
    );
}

function inboxTime(string $clock, int $days = 0): CarbonImmutable
{
    return inboxDay($days)->setTimeFromTimeString($clock);
}

function inboxWatermarkCursor(CarbonInterface $at): string
{
    return (string) json_encode(['watermark' => $at->toIso8601String()]);
}

function incomingComment(string $id, ?string $parent = null, MessageDirection $direction = MessageDirection::Inbound, ?CarbonImmutable $at = null): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::channelPost('at://did:plc:me/app.bsky.feed.post/root1', 'My post', [], 'https://bsky.app/profile/me/post/root1', inboxDay(-1), 'root1'),
        platformMessageId: $id,
        platformParentId: $parent,
        direction: $direction,
        authorPlatformId: $direction === MessageDirection::Outbound ? 'did:plc:me' : 'did:plc:fan',
        authorName: 'Fan',
        authorUsername: 'fan.bsky.social',
        authorAvatarUrl: null,
        body: 'Nice post',
        media: [],
        platformUrl: null,
        platformCreatedAt: $at ?? inboxTime('10:00'),
    );
}

function incomingMention(string $id, ?string $parent = null, MessageDirection $direction = MessageDirection::Inbound, string $subjectId = 'at://did:plc:fan/app.bsky.feed.post/m1', ?CarbonImmutable $at = null): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Mention,
        subject: IncomingSubject::post($subjectId, 'Hey @me look', [], 'https://bsky.app/profile/fan/post/m1', inboxDay(), new IncomingParticipant('Fan', 'fan.bsky.social', null)),
        platformMessageId: $id,
        platformParentId: $parent,
        direction: $direction,
        authorPlatformId: $direction === MessageDirection::Outbound ? 'did:plc:me' : 'did:plc:fan',
        authorName: 'Fan',
        authorUsername: 'fan.bsky.social',
        authorAvatarUrl: null,
        body: 'Hey @me look',
        media: [],
        platformUrl: null,
        platformCreatedAt: $at ?? inboxTime('10:00'),
    );
}

function blueskyJwtWithScope(string $scope): string
{
    $encode = fn (array $part): string => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');

    return "{$encode(['alg' => 'ES256K', 'typ' => 'at+jwt'])}.{$encode(['scope' => $scope, 'sub' => 'did:plc:me'])}.signature";
}

function fakeInboxDriver(InboxDriver $driver): void
{
    app()->instance(InboxDrivers::class, new class($driver) extends InboxDrivers
    {
        public function __construct(private InboxDriver $driver) {}

        public function forPlatform(Platform $platform): ?InboxDriver
        {
            return $this->driver;
        }
    });
}

function fakeDirectMessageDriver(?int $windowHours = 24, int $maxLength = 1000, ReplyLengthUnit $lengthUnit = ReplyLengthUnit::Bytes): InboxDriver&DirectMessageDriver
{
    $driver = new class($windowHours, $maxLength, $lengthUnit) implements DirectMessageDriver, InboxDriver, SendsDirectMessages, SendsReplies
    {
        /** @var list<array{conversation: string, text: string}> */
        public array $sent = [];

        public function __construct(private ?int $windowHours, private int $max, private ReplyLengthUnit $unit) {}

        public function conversationKinds(): array
        {
            return [ConversationKind::Comment, ConversationKind::DirectMessage];
        }

        public function poll(SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): InboxSyncRead
        {
            return InboxSyncRead::caughtUp([], $cursor);
        }

        public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage
        {
            return new SentMessage('reply-'.Str::random(6), null, CarbonImmutable::now());
        }

        public function replyLimit(SocialAccount $account): MessageLimit
        {
            return new MessageLimit(1000, ReplyLengthUnit::Characters);
        }

        public function prefillsMention(): bool
        {
            return false;
        }

        public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage
        {
            $this->sent[] = ['conversation' => $conversation->id, 'text' => $text];

            return new SentMessage('mid-'.count($this->sent), null, CarbonImmutable::now());
        }

        public function directMessageText(InboxConversation $conversation, string $text): string
        {
            return $text;
        }

        public function directMessageLimit(SocialAccount $account): MessageLimit
        {
            return new MessageLimit($this->max, $this->unit);
        }

        public function hasReplyWindow(): bool
        {
            return $this->windowHours !== null;
        }

        public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
        {
            return $this->windowHours === null ? null : $lastInboundAt?->addHours($this->windowHours);
        }
    };

    fakeInboxDriver($driver);

    return $driver;
}

function incomingDirectMessage(string $id, MessageDirection $direction = MessageDirection::Inbound, ?CarbonImmutable $at = null, string $participant = 'igsid-1', bool $removed = false): IncomingMessage
{
    $isOutbound = $direction === MessageDirection::Outbound;

    return new IncomingMessage(
        kind: ConversationKind::DirectMessage,
        subject: IncomingSubject::directConversation($participant, new IncomingParticipant('Ana Fan', 'ana.fan', 'https://cdn.example/ana.jpg'), null),
        platformMessageId: $id,
        platformParentId: null,
        direction: $direction,
        authorPlatformId: $isOutbound ? 'ig-me' : $participant,
        authorName: $isOutbound ? 'Me' : 'Ana Fan',
        authorUsername: $isOutbound ? 'me' : 'ana.fan',
        authorAvatarUrl: null,
        body: 'Hi there',
        media: [],
        platformUrl: null,
        platformCreatedAt: $at ?? inboxTime('10:00'),
        removed: $removed,
    );
}

/**
 * A JavaScript expression, about `element`, true once the element is laid out
 * and fully inside the viewport. Pass it to waitForState().
 */
function inViewport(): string
{
    return '(r => r.width > 0 && r.height > 0 && r.top >= 0 && r.left >= 0 && r.bottom <= window.innerHeight && r.right <= window.innerWidth)(element.getBoundingClientRect())';
}

/**
 * Wait until both elements exist and the expression, written about their
 * boxes `a` and `b` (DOMRect), is true: "a.bottom <= b.top".
 */
function waitForLayout(mixed $page, string $first, string $second, string $expression): void
{
    $first = jsSelector($first);
    $second = jsSelector($second);

    waitForCondition($page, "((x, y) => Boolean(x && y && ((a, b) => {$expression})(x.getBoundingClientRect(), y.getBoundingClientRect())))(document.querySelector({$first}), document.querySelector({$second}))");
}

/**
 * A second post with one open comment in the same workspace.
 */
function createSecondInboxConversation(InboxConversation $conversation, string $subject = 'Second post'): InboxConversation
{
    $second = InboxConversation::factory()->create([
        'social_account_id' => $conversation->social_account_id,
        'workspace_id' => $conversation->workspace_id,
        'subject_text' => $subject,
    ]);
    InboxMessage::factory()->for($second, 'conversation')->create(['body' => 'Nice one']);
    RecountInboxConversation::execute($second);

    return $second;
}

function broadcastInboxUpdate(mixed $page, InboxConversation $conversation): void
{
    broadcastToPage($page, "workspace.{$conversation->workspace_id}", 'inbox.updated', [
        'conversation_id' => $conversation->id,
        'kind' => $conversation->kind->value,
        'channel_id' => $conversation->social_account_id,
    ]);
}

function resolveInboxConversationElsewhere(mixed $page, InboxConversation $conversation): void
{
    InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->update(['resolved_at' => now()]);
    RecountInboxConversation::execute($conversation);
    broadcastInboxUpdate($page, $conversation);
}

/**
 * A mention conversation of the channel with one open mention.
 */
function createInboxMention(InboxConversation $commentConversation): InboxMessage
{
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $commentConversation->social_account_id,
        'kind' => ConversationKind::Mention,
        'subject_text' => 'Shoutout to @me',
        'participant_username' => 'fan.bsky.social',
    ]);
    $mention = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => $conversation->platform_conversation_id,
        'platform_message_hash' => $conversation->platform_conversation_hash,
        'body' => 'Shoutout to @me',
        'author_username' => 'fan.bsky.social',
    ]);
    RecountInboxConversation::execute($conversation);

    return $mention;
}

function offerTestOwner(): User
{
    $account = Account::factory()->create();
    $user = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $user->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->refresh();
}

function offerTestSubscribe(Account $account, string $status = 'active'): void
{
    $uuid = fake()->uuid();

    $account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => "sub_test_{$uuid}",
        'stripe_status' => $status,
        'stripe_price' => 'price_123',
        'ends_at' => $status === 'canceled' ? now()->subDay() : null,
    ]);
}

function completeWelcomeThroughGoals(User $user): void
{
    $user->update([
        'persona' => Persona::Agency->value,
        'goals' => [Goal::SaveTime->value],
    ]);
}

function completeWelcomeThroughSoftware(User $user): void
{
    completeWelcomeThroughGoals($user);
    $user->update(['previous_software' => PreviousSoftware::Buffer->value]);
}
