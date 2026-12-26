<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Status;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Inbox\HandleMetaWebhook;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Drivers\InstagramLoginInboxDriver;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    setInboxNetworksEnabled(true);
    config()->set('services.facebook.client_secret', 'fb-secret');
    config()->set('services.instagram.client_secret', 'ig-secret');
    config()->set('services.threads.client_secret', 'th-secret');
    config()->set('trypost.inbox.webhooks.meta_verify_token', 'verify-me');
    $this->graph = config('trypost.platforms.facebook.graph_api');
});

function postMetaWebhook(TestCase $test, string $body, ?string $secret): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($secret !== null) {
        $server['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    return $test->call('POST', route('webhooks.meta.store'), [], [], [], $server, $body);
}

function metaFixture(string $name): string
{
    return (string) file_get_contents(base_path("tests/fixtures/inbox/{$name}.json"));
}

/** @return array<string, mixed> */
function metaPayload(string $name, array $overrides = []): array
{
    return array_replace_recursive(json_decode(metaFixture($name), true), $overrides);
}

function facebookInboxPage(array $attributes = [], bool $withPost = true): SocialAccount
{
    $account = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null, ...$attributes]);

    if ($withPost) {
        Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'page-1_post-1', 'content' => 'Our news']);
    }

    return $account;
}

function fakeFacebookPost(string $graph): void
{
    Http::fake(["{$graph}/page-1_post-1*" => Http::response(['id' => 'page-1_post-1', 'message' => 'Our news', 'permalink_url' => 'https://www.facebook.com/page-1/posts/1'])]);
}

test('the verification echoes the challenge', function (): void {
    $this->get(route('webhooks.meta.verify').'?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=1158201444')
        ->assertOk()
        ->assertContent('1158201444');
});

test('a wrong verify token is refused', function (): void {
    $this->get(route('webhooks.meta.verify').'?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1')->assertForbidden();
});

test('a verification that is not a subscribe is refused even with the right token', function (): void {
    $this->get(route('webhooks.meta.verify', ['hub.mode' => 'unsubscribe', 'hub.verify_token' => 'verify-me', 'hub.challenge' => '1']))->assertForbidden();
});

test('an unset verify token refuses everything', function (): void {
    config()->set('trypost.inbox.webhooks.meta_verify_token', null);

    $this->get(route('webhooks.meta.verify').'?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
});

test('a validly signed delivery queues HandleMetaWebhook on the inbox queue', function (): void {
    Queue::fake();

    postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'fb-secret')->assertOk();

    Queue::assertPushedOn('inbox', HandleMetaWebhook::class);
});

test('a delivery starts no session and sets no cookie', function (): void {
    Queue::fake();
    config()->set('session.driver', 'database');

    $response = postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'fb-secret')->assertOk();

    expect($response->headers->getCookies())->toBe([]);
    $this->assertDatabaseCount('sessions', 0);
    Queue::assertPushedOn('inbox', HandleMetaWebhook::class);
});

test('the verification starts no session and sets no cookie', function (): void {
    config()->set('session.driver', 'database');

    $response = $this->get(route('webhooks.meta.verify').'?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=1')->assertOk();

    expect($response->headers->getCookies())->toBe([]);
    $this->assertDatabaseCount('sessions', 0);
});

test('deliveries signed with any configured meta app secret are accepted', function (string $fixture, string $secret): void {
    Queue::fake();

    postMetaWebhook($this, metaFixture($fixture), $secret)->assertOk();

    Queue::assertPushed(HandleMetaWebhook::class);
})->with([
    'instagram login' => ['instagram-comment', 'ig-secret'],
    'threads' => ['threads-reply', 'th-secret'],
]);

test('a bad signature is 401 and queues nothing', function (): void {
    Queue::fake();

    postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'wrong')->assertUnauthorized();

    Queue::assertNothingPushed();
});

test('a delivery signed with an empty key is 401 while an app secret is unset', function (): void {
    Queue::fake();
    config()->set('services.threads.client_secret', '');

    postMetaWebhook($this, metaFixture('facebook-feed-comment'), '')->assertUnauthorized();

    Queue::assertNothingPushed();
});

test('a missing signature is 401', function (): void {
    Queue::fake();

    postMetaWebhook($this, metaFixture('facebook-feed-comment'), null)->assertUnauthorized();

    Queue::assertNothingPushed();
});

test('the signature covers the raw body', function (): void {
    Queue::fake();
    $body = str_replace('Great news', 'Café news', metaFixture('facebook-feed-comment'));

    postMetaWebhook($this, $body, 'fb-secret')->assertOk();

    Queue::assertPushed(HandleMetaWebhook::class);
});

test('irrelevant deliveries are acknowledged without a job', function (): void {
    Queue::fake();
    $body = (string) json_encode(metaPayload('facebook-feed-comment', ['entry' => [['changes' => [['value' => ['item' => 'like']]]]]]));

    postMetaWebhook($this, $body, 'fb-secret')->assertOk();

    Queue::assertNothingPushed();
});

test('an install with no inbox network still answers the verification and stores no event', function (): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);

    $this->get(route('webhooks.meta.verify').'?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=1158201444')
        ->assertOk()
        ->assertContent('1158201444');
    postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'fb-secret')->assertOk();
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->count())->toBe(0);
});

test('a facebook comment lands in the page inbox', function (): void {
    $account = facebookInboxPage();
    fakeFacebookPost($this->graph);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    $message = InboxMessage::query()->sole();

    expect($message->social_account_id)->toBe($account->id)
        ->and($message->platform_message_id)->toBe('post-1_c1')
        ->and($message->conversation->open_count)->toBe(1)
        ->and($message->conversation->post_id)->not->toBeNull()
        ->and($message->conversation->subject()->text)->toBe('Our news');
});

test('a delivery fans out to every workspace that connected the page', function (): void {
    $first = facebookInboxPage();
    $second = facebookInboxPage();
    fakeFacebookPost($this->graph);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->pluck('social_account_id')->sort()->values()->all())->toBe(collect([$first->id, $second->id])->sort()->values()->all())
        ->and(InboxConversation::query()->distinct()->pluck('workspace_id')->all())->toHaveCount(2);
});

test('an instagram login channel is matched by its professional account id', function (): void {
    $account = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create([
        'platform_user_id' => 'app-scoped-1',
        'token_expires_at' => now()->addDays(30),
        'meta' => ['ig_user_id' => '17841400000000001'],
    ]);
    Http::fake();

    HandleMetaWebhook::dispatchSync(metaPayload('instagram-comment'));

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($account->id);
});

test('an instagram channel connected through facebook is matched by its platform id', function (): void {
    $account = SocialAccount::factory()->instagramFacebook()->withInboxCommentScopes()->create([
        'platform_user_id' => '17841400000000001',
        'token_expires_at' => null,
    ]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => '18000000000000001']);
    Http::fake();

    HandleMetaWebhook::dispatchSync(metaPayload('instagram-comment'));

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($account->id);
});

test('a page feed comment never reaches an instagram channel of the same page', function (): void {
    SocialAccount::factory()->instagramFacebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    Http::fake();

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->count())->toBe(0);
});

test('a threads reply lands in the post owner inbox', function (): void {
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root-1']);
    Http::fake();

    HandleMetaWebhook::dispatchSync(metaPayload('threads-reply'));

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($account->id);
});

test('a threads delete removes the reply from every channel that keeps a copy', function (): void {
    $author = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-2', 'token_expires_at' => now()->addDays(30)]);
    $answered = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'token_expires_at' => now()->addDays(30)]);
    $bystander = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-3', 'token_expires_at' => now()->addDays(30)]);
    $copy = ['platform_message_id' => 'reply-1', 'platform_message_hash' => PlatformIdHash::hash('reply-1')];
    $sent = InboxMessage::factory()->sentFromTryPost()->for(InboxConversation::factory()->for($author, 'socialAccount'), 'conversation')->create($copy);
    $received = InboxMessage::factory()->for(InboxConversation::factory()->for($answered, 'socialAccount'), 'conversation')->create($copy);
    $other = InboxMessage::factory()->for(InboxConversation::factory()->for($bystander, 'socialAccount'), 'conversation')->create();
    Http::fake();

    postMetaWebhook($this, metaFixture('threads-delete'), 'th-secret')->assertOk();

    expect($sent->fresh()->removed_at)->not->toBeNull()
        ->and($received->fresh()->removed_at)->not->toBeNull()
        ->and($received->conversation->fresh()->open_count)->toBe(0)
        ->and($other->fresh()->removed_at)->toBeNull();
    Http::assertNothingSent();
});

test('a feed comment reaches no channel without inbox access, with the inbox disabled, disconnected or without app access', function (Closure $setup): void {
    $account = facebookInboxPage();
    $setup($account);
    fakeFacebookPost($this->graph);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->count())->toBe(0);
})->with([
    'without inbox access' => [fn (SocialAccount $account) => $account->forceFill(['scopes' => ['pages_manage_posts']])->save()],
    'with the inbox off' => [fn () => setInboxNetworksEnabled(false)],
    'disconnected' => [fn (SocialAccount $account) => $account->forceFill(['status' => Status::Disconnected])->save()],
    'without app access' => [fn (SocialAccount $account) => removeAppAccess($account->workspace->account)],
]);

test('a facebook remove deletes the stored comment from the open count', function (): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment', ['entry' => [['changes' => [['value' => ['verb' => 'remove']]]]]]));

    $message = InboxMessage::query()->sole();

    expect($message->removed_at)->not->toBeNull()
        ->and($message->conversation->fresh()->open_count)->toBe(0);
});

test('a page hiding a comment marks it hidden and showing it again clears it, keeping its author and its place in the open count', function (): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));
    $byPage = ['entry' => [['changes' => [['value' => ['from' => ['id' => 'page-1', 'name' => 'Acme']]]]]]];

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment', array_replace_recursive($byPage, ['entry' => [['changes' => [['value' => ['verb' => 'hide']]]]]])));
    $message = InboxMessage::query()->sole();

    expect($message->hidden_at)->not->toBeNull()
        ->and($message->author_name)->not->toBe('Acme')
        ->and($message->conversation->fresh()->open_count)->toBe(1);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment', array_replace_recursive($byPage, ['entry' => [['changes' => [['value' => ['verb' => 'unhide']]]]]])));

    expect($message->fresh()->hidden_at)->toBeNull();
});

test('a later read that does not say whether a comment is hidden keeps it hidden', function (): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment', ['entry' => [['changes' => [['value' => ['verb' => 'hide', 'from' => ['id' => 'page-1', 'name' => 'Acme']]]]]]]));

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment', ['entry' => [['changes' => [['value' => ['message' => 'Edited', 'verb' => 'edited']]]]]]));

    $message = InboxMessage::query()->sole();

    expect($message->body)->toBe('Edited')
        ->and($message->hidden_at)->not->toBeNull();
});

test('a repeated delivery stores one message', function (): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->count())->toBe(1);
    Http::assertNothingSent();
});

test('one failing channel does not stop the others', function (): void {
    $attributes = ['token_expires_at' => now()->addDays(30), 'meta' => ['ig_user_id' => '17841400000000001']];
    $failing = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create($attributes);
    $working = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create($attributes);
    Http::fake();
    $real = new InstagramLoginInboxDriver;

    $this->partialMock(InstagramLoginInboxDriver::class, function ($mock) use ($failing, $real): void {
        $mock->shouldReceive('webhookEvents')->andReturnUsing(function (SocialAccount $account, array $value, int $time) use ($failing, $real) {
            if ($account->is($failing)) {
                throw new TokenExpiredException('expired');
            }

            return $real->webhookEvents($account, $value, $time);
        });
    });

    HandleMetaWebhook::dispatchSync(metaPayload('instagram-comment'));

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($working->id)
        ->and($failing->fresh()->status)->toBe(Status::TokenExpired);
});

test('a comment on a post not imported yet reads that post once with the channel token', function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class, ImportExternalPostMedia::class]);
    $account = facebookInboxPage(withPost: false);
    Http::fake(["{$this->graph}/page-1_post-1*" => Http::response(['id' => 'page-1_post-1', 'message' => 'Our news', 'created_time' => inboxTime('10:00', -1)->format('Y-m-d\TH:i:sO'), 'permalink_url' => 'https://www.facebook.com/page-1/posts/1', 'from' => ['id' => 'page-1']])]);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->sole()->conversation->post->platform_post_id)->toBe('page-1_post-1');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', "Bearer {$account->access_token}"));
});

test('a comment on a visitor post in the Page feed is dropped without importing that post', function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class, ImportExternalPostMedia::class]);
    $account = facebookInboxPage(withPost: false);
    Http::fake(["{$this->graph}/page-1_post-1*" => Http::response(['id' => 'page-1_post-1', 'message' => 'Hi page!', 'created_time' => inboxTime('10:00', -1)->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'visitor-9']])]);

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));

    expect(InboxMessage::query()->count())->toBe(0)
        ->and(AnalyticsPublication::query()->where('social_account_id', $account->id)->count())->toBe(0)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
    Http::assertSent(fn (Request $request): bool => str_contains((string) data_get($request->data(), 'fields'), 'from{id}'));
});

test('an outage on every channel is left to the job retries', function (): void {
    facebookInboxPage();
    $this->mock(FacebookInboxDriver::class)->shouldReceive('webhookEvents')->andThrow(new PlatformUnavailableException('down'));

    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));
})->throws(PlatformUnavailableException::class);

test('an outage on one channel retries the delivery for that channel only', function (): void {
    $failing = facebookInboxPage();
    $working = facebookInboxPage();
    fakeFacebookPost($this->graph);
    $real = new FacebookInboxDriver;

    $this->partialMock(FacebookInboxDriver::class, function ($mock) use ($failing, $real): void {
        $mock->shouldReceive('webhookEvents')->andReturnUsing(function (SocialAccount $account, array $value) use ($failing, $real) {
            if ($account->is($failing)) {
                throw new PlatformUnavailableException('down');
            }

            return $real->webhookEvents($account, $value);
        });
    });

    Queue::fake([HandleMetaWebhook::class]);

    (new HandleMetaWebhook(metaPayload('facebook-feed-comment')))->handle();

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($working->id);
    Queue::assertPushed(HandleMetaWebhook::class, fn (HandleMetaWebhook $job): bool => $job->retriedAccountIds === [$failing->id] && $job->payload === metaPayload('facebook-feed-comment'));
});

test('a delivery retried for one channel stores it for that channel only', function (): void {
    $retried = facebookInboxPage();
    facebookInboxPage();
    fakeFacebookPost($this->graph);

    HandleMetaWebhook::retryFor(metaPayload('facebook-feed-comment'), [$retried->id])->handle();

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($retried->id);
});

test('rejected signatures are logged as an error once an hour and never at another level', function (): void {
    Log::spy();

    postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'wrong')->assertUnauthorized();
    postMetaWebhook($this, metaFixture('facebook-feed-comment'), 'wrong')->assertUnauthorized();

    Log::shouldHaveReceived('error')->with('Meta webhook signature rejected', Mockery::on(fn (array $context): bool => array_is_list($context['headers'])))->once();
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('debug');
});

test('webhook deliveries start no session and set no cookie', function (): void {
    $body = metaFixture('facebook-feed-comment');

    $delivery = postMetaWebhook($this, $body, 'fb-secret')->assertOk();
    $check = $this->get(route('webhooks.meta.verify', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify-me', 'hub.challenge' => 'abc']))->assertOk();

    expect($delivery->headers->getCookies())->toBe([])
        ->and($check->headers->getCookies())->toBe([]);
});

test('a verification with array query values is refused, not a server error', function (array $query): void {
    $this->get(route('webhooks.meta.verify', $query))->assertForbidden();
})->with([
    'token' => [['hub.mode' => 'subscribe', 'hub.verify_token' => ['verify-me'], 'hub.challenge' => 'abc']],
    'challenge' => [['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify-me', 'hub.challenge' => ['abc']]],
]);

test('a channel that fails for an unexpected reason is reported without its token and the others still store theirs', function (): void {
    Exceptions::fake();
    $attributes = ['token_expires_at' => now()->addDays(30), 'meta' => ['ig_user_id' => '17841400000000001']];
    $failing = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create($attributes);
    $working = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create($attributes);
    Http::fake();
    $real = new InstagramLoginInboxDriver;

    $this->partialMock(InstagramLoginInboxDriver::class, function ($mock) use ($failing, $real): void {
        $mock->shouldReceive('webhookEvents')->andReturnUsing(function (SocialAccount $account, array $value, int $time) use ($failing, $real) {
            if ($account->is($failing)) {
                throw new RuntimeException('Read failed for ?access_token=secret-token');
            }

            return $real->webhookEvents($account, $value, $time);
        });
    });

    HandleMetaWebhook::dispatchSync(metaPayload('instagram-comment'));

    expect(InboxMessage::query()->sole()->social_account_id)->toBe($working->id)
        ->and($failing->fresh()->status)->toBe(Status::Connected);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), 'access_token=[REDACTED]')
        && ! str_contains($exception->getMessage(), 'secret-token'));
});

test('a threads delete of a reply still waiting for its post drops it and keeps it from landing later', function (): void {
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    InboxPendingMessage::factory()->create([
        'social_account_id' => $account->id,
        'platform_post_id' => 'root-1',
        'platform_post_hash' => PlatformIdHash::hash('root-1'),
        'platform_message_hash' => PlatformIdHash::hash('reply-1'),
    ]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root-1']);
    Http::fake();

    postMetaWebhook($this, metaFixture('threads-delete'), 'th-secret')->assertOk();

    expect(InboxPendingMessage::query()->count())->toBe(0);

    HandleMetaWebhook::dispatchSync(metaPayload('threads-reply'));

    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull();
})->with([
    'a deadlock' => ['Deadlock found when trying to get lock'],
    'a lost connection' => ['SQLSTATE[08006]: server closed the connection unexpectedly'],
]);

test('a threads delivery without a time is observed when it arrives', function (): void {
    $this->freezeSecond();
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['platform_user_id' => 'threads-user-1', 'username' => 'brand', 'token_expires_at' => now()->addDays(30)]);
    Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'root-1']);
    Http::fake();
    $payload = metaPayload('threads-reply');
    unset($payload['time']);

    HandleMetaWebhook::dispatchSync($payload);

    expect(InboxMessage::query()->sole()->observed_at?->equalTo(now()))->toBeTrue();
});

test('a messaging entry for an object that is neither a page nor instagram reaches no channel', function (): void {
    $page = facebookInboxPage(withPost: false);
    $page->forceFill(['scopes' => SocialAccount::factory()->facebook()->withDirectMessageScopes()->make()->scopes])->save();
    Http::preventStrayRequests();

    HandleMetaWebhook::dispatchSync(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'page-1', 'time' => now()->getTimestamp(), 'messaging' => [[
        'sender' => ['id' => 'psid-1'],
        'recipient' => ['id' => 'page-1'],
        'timestamp' => now()->getTimestampMs(),
        'message' => ['mid' => 'm-1', 'text' => 'Hello'],
    ]]]]]);

    expect(InboxMessage::query()->count())->toBe(0);
});

test('a removal the database fails to store is left to the job retries instead of being lost', function (string $error): void {
    facebookInboxPage();
    fakeFacebookPost($this->graph);
    HandleMetaWebhook::dispatchSync(metaPayload('facebook-feed-comment'));
    $removal = metaPayload('facebook-feed-comment', ['entry' => [['changes' => [['value' => ['verb' => 'remove']]]]]]);
    $failed = false;
    DB::beforeExecuting(function (string $query, array $bindings) use (&$failed, $error): void {
        if (! $failed && str_contains($query, 'removed_at') && str_starts_with(strtolower($query), 'update')) {
            $failed = true;

            throw new QueryException('pgsql', $query, $bindings, new PDOException($error));
        }
    });

    expect(fn () => (new HandleMetaWebhook($removal))->handle())->toThrow(PDOException::class)
        ->and(InboxMessage::query()->sole()->removed_at)->toBeNull();

    (new HandleMetaWebhook($removal))->handle();

    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull();
})->with([
    'a deadlock' => ['Deadlock found when trying to get lock'],
    'a lost connection' => ['SQLSTATE[08006]: server closed the connection unexpectedly'],
]);

test('a live comment delivery lands like a comment, and only on a channel with inbox access', function (Closure $access, int $stored): void {
    $account = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create([
        'platform_user_id' => 'app-scoped-1',
        'token_expires_at' => now()->addDays(30),
        'meta' => ['ig_user_id' => '17841400000000001'],
    ]);
    $access($account);
    $post = Post::factory()->forAccount($account)->published()->create(['platform_post_id' => '18000000000000001']);
    Http::fake();
    $payload = metaPayload('instagram-comment', ['entry' => [['changes' => [['field' => 'live_comments']]]]]);

    HandleMetaWebhook::dispatchSync($payload);

    expect(HandleMetaWebhook::isRelevant($payload))->toBeTrue()
        ->and(InboxConversation::query()->where('social_account_id', $account->id)->where('kind', ConversationKind::Comment)->where('post_id', $post->id)->count())->toBe($stored)
        ->and(InboxMessage::query()->where('social_account_id', $account->id)->where('platform_message_hash', PlatformIdHash::hash('17900000000000001'))->count())->toBe($stored);
})->with([
    'with inbox access' => [fn (SocialAccount $account) => null, 1],
    'without inbox access' => [fn (SocialAccount $account) => $account->forceFill(['scopes' => ['instagram_business_basic']])->save(), 0],
]);
