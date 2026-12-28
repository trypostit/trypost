<?php

declare(strict_types=1);

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\RetryOutboundInboxMessage;
use App\Actions\Inbox\SendInboxDirectMessage;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Actions\Wallet\ReconcileXCharges;
use App\Actions\Wallet\RecordWalletEntry;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Post\Origin;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Http\Resources\Api\InboxMessageResource;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\Drivers\X\XConversationRoots;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    enableInboxOnlyFor(Platform::X);
    Queue::fake([CheckWalletBalance::class]);

    $this->account = SocialAccount::factory()->x()->withDirectMessageScopes()->create([
        'platform_user_id' => '1',
        'username' => 'brand',
        'x_inbox_enabled_at' => now()->subHour(),
    ]);
    subscribeAccount($this->account->workspace->account);
    $this->wallet = fundWalletThroughLedger($this->account->workspace->account->wallet, 1_000_000);
    $this->user = $this->account->workspace->owner;

    $mentions = InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'kind' => ConversationKind::Mention,
        'platform_conversation_id' => '500',
        'platform_conversation_hash' => PlatformIdHash::of('500'),
    ]);
    $this->parent = InboxMessage::factory()->create([
        'inbox_conversation_id' => $mentions->id,
        'platform_message_id' => '501',
        'platform_message_hash' => PlatformIdHash::of('501'),
        'author_platform_id' => '9',
        'author_username' => 'fan',
    ]);
    $this->directMessages = InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'kind' => ConversationKind::DirectMessage,
        'platform_conversation_id' => '1-9',
        'platform_conversation_hash' => PlatformIdHash::of('1-9'),
        'participant_username' => 'fan',
    ]);
    InboxMessage::factory()->create([
        'inbox_conversation_id' => $this->directMessages->id,
        'platform_message_id' => '700',
        'platform_message_hash' => PlatformIdHash::of('700'),
        'author_platform_id' => '9',
    ]);

    $this->tweetsUrl = config('trypost.platforms.x.api').'/tweets';
    $this->directMessageUrl = config('trypost.platforms.x.api').'/dm_conversations/with/9/messages';
});

function xInboxNeverSent(int $errno): ConnectionException
{
    $previous = new ConnectException("cURL error {$errno}", new GuzzleRequest('POST', config('trypost.platforms.x.api').'/tweets'), null, ['errno' => $errno]);

    return new ConnectionException($previous->getMessage(), 0, $previous);
}

function xInboxSending(InboxMessage $parent, string $text): InboxMessage
{
    return InboxMessage::query()->create([
        'inbox_conversation_id' => $parent->inbox_conversation_id,
        'social_account_id' => $parent->social_account_id,
        'parent_id' => $parent->id,
        'root_id' => $parent->id,
        'direction' => MessageDirection::Outbound,
        'origin' => Origin::TryPost,
        'delivery_status' => DeliveryStatus::Sending,
        'author_platform_id' => '1',
        'body' => $text,
        'platform_created_at' => now(),
    ]);
}

test('a reply is charged 0.015 and sent', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['data' => ['id' => '777', 'text' => 'Thanks!']], 201)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    $charge = walletCharges()->sole();
    expect($reply->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($reply->platform_message_id)->toBe('777')
        ->and($reply->platform_url)->toBe(config('trypost.platforms.x.web').'/brand/status/777')
        ->and($charge->operation)->toBe(Operation::XPostCreate)
        ->and($charge->amount_micros)->toBe(-15_000)
        ->and($charge->settled_at)->not->toBeNull()
        ->and($charge->idempotency_key)->toBe("x-inbox-reply:{$this->parent->id}:".sha1('Thanks!'))
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->url() === $this->tweetsUrl
        && $request['text'] === 'Thanks!'
        && data_get($request->data(), 'reply.in_reply_to_tweet_id') === '501');
});

test('a reply with a link is charged 0.20', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['data' => ['id' => '778', 'text' => 'See trypost.it']], 201)]);

    ReplyToInboxMessage::execute($this->parent, $this->user, 'See https://trypost.it');

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XPostCreateWithLink)
        ->and($charge->amount_micros)->toBe(-200_000)
        ->and($charge->settled_at)->not->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 200_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a refused reply is refunded and says why', function (): void {
    Http::fake([$this->tweetsUrl => Http::response([
        'title' => 'Forbidden',
        'type' => 'https://api.x.com/2/problems/not-authorized-for-resource',
        'detail' => 'You are not permitted to reply to this post.',
    ], 403)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    $charge = walletCharges()->sole();
    $refund = walletRefunds()->sole();
    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::ReplyNotAllowed)
        ->and($charge->settled_at)->not->toBeNull()
        ->and($refund->refunded_transaction_id)->toBe($charge->id)
        ->and($refund->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a refused reply whose refund fails at once still says why and is refunded by the queue', function (): void {
    Exceptions::fake();
    Http::fake([$this->tweetsUrl => Http::response([
        'title' => 'Forbidden',
        'type' => 'https://api.x.com/2/problems/not-authorized-for-resource',
        'detail' => 'You are not permitted to reply to this post.',
    ], 403)]);
    $this->app->bind(SettleWalletChargeAction::class, fn ($app) => new class($app->make(RecordWalletEntry::class)) extends SettleWalletChargeAction
    {
        public static bool $failed = false;

        public function execute(WalletTransaction $charge, ChargeOutcome $outcome, int $returnedQuantity = 0, ?string $xPostId = null, bool $skipsIfResent = false, array $paidXResources = []): bool
        {
            if (! self::$failed) {
                self::$failed = true;

                throw new RuntimeException('Deadlock.');
            }

            return parent::execute($charge, $outcome, $returnedQuantity, $xPostId, $skipsIfResent, $paidXResources);
        }
    });

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::ReplyNotAllowed)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an invalid-request refusal is refunded and can be retried', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['title' => 'Invalid Request', 'type' => 'https://api.x.com/2/problems/invalid-request'], 400)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::Failed)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(InboxMessageResource::make($reply)->resolve(HttpRequest::create('/'))['can_retry'])->toBeTrue()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a reply that never reached X is refunded and can be retried', function (int $errno): void {
    $reachesX = false;
    Http::fake([$this->tweetsUrl => function () use (&$reachesX, $errno) {
        if (! $reachesX) {
            throw xInboxNeverSent($errno);
        }

        return Http::response(['data' => ['id' => '779', 'text' => 'Thanks!']], 201);
    }]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::Failed)
        ->and(walletCharges()->sole()->settled_at)->not->toBeNull()
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(InboxMessageResource::make($reply)->resolve(HttpRequest::create('/'))['can_retry'])->toBeTrue()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);

    $reachesX = true;
    RetryOutboundInboxMessage::execute($reply, $this->user);

    $charges = walletCharges();
    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($charges)->toHaveCount(2)
        ->and($charges->last()->attempt)->toBe(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'host not resolved' => [CURLE_COULDNT_RESOLVE_HOST],
    'connection refused' => [CURLE_COULDNT_CONNECT],
]);

test('an unanswered reply keeps its charge and cannot be retried for free', function (Closure $response): void {
    Http::fake([$this->tweetsUrl => $response]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    $charge = walletCharges()->sole();
    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($charge->unconfirmed_at)->not->toBeNull()
        ->and($charge->settled_at)->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(InboxMessageResource::make($reply)->resolve(HttpRequest::create('/'))['can_retry'])->toBeFalse()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    expect(fn () => RetryOutboundInboxMessage::execute($reply, $this->user))
        ->toThrow(ValidationException::class, __('inbox.errors.unconfirmed_retry', ['network' => 'X']));
    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
})->with([
    'a timeout' => [fn () => fn () => throw new ConnectionException('Timed out')],
    'a cURL timeout' => [fn () => fn () => throw xInboxNeverSent(CURLE_OPERATION_TIMEDOUT)],
    'a server error' => [fn () => fn () => Http::response(['title' => 'Service Unavailable'], 503)],
    'a request timeout' => [fn () => fn () => Http::response([], 408)],
    'an answer without an id' => [fn () => fn () => Http::response(['data' => []], 201)],
]);

test('a direct message is charged 0.015', function (): void {
    Http::fake([$this->directMessageUrl => Http::response(['data' => ['dm_conversation_id' => '1-9', 'dm_event_id' => '801']], 201)]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    $charge = walletCharges()->sole();
    expect($message->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($message->platform_message_id)->toBe('801')
        ->and($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->amount_micros)->toBe(-15_000)
        ->and($charge->settled_at)->not->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->url() === $this->directMessageUrl && $request['text'] === 'Hello there');
});

test('a direct message with a link is checked and charged as a direct message', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 100_000);
    Http::fake([$this->directMessageUrl => Http::response(['data' => ['dm_conversation_id' => '1-9', 'dm_event_id' => '802']], 201)]);

    SendInboxDirectMessage::execute($this->directMessages, $this->user, 'See https://trypost.it');

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->amount_micros)->toBe(-15_000)
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(100_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an unanswered direct message keeps its charge', function (): void {
    Http::fake([$this->directMessageUrl => Http::response(['data' => ['dm_conversation_id' => '1-9']], 201)]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    $charge = walletCharges()->sole();
    expect($message->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->unconfirmed_at)->not->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message X answers with a server error or a timeout status keeps its charge and cannot be retried', function (int $status): void {
    Http::fake([$this->directMessageUrl => Http::response(['title' => 'Service Unavailable'], $status)]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    $charge = walletCharges()->sole();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($message->canRetry())->toBeFalse()
        ->and($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->unconfirmed_at)->not->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([503, 408]);

test('a direct message that times out keeps its charge and cannot be retried for free', function (): void {
    Http::fake([$this->directMessageUrl => fn () => throw xInboxNeverSent(CURLE_OPERATION_TIMEDOUT)]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    $charge = walletCharges()->sole();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->unconfirmed_at)->not->toBeNull()
        ->and($charge->settled_at)->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    expect(fn () => RetryOutboundInboxMessage::execute($message, $this->user))
        ->toThrow(ValidationException::class, __('inbox.errors.unconfirmed_retry', ['network' => 'X']));
});

test('without balance the reply is refused before it is queued and nothing is charged', function (): void {
    Http::fake();
    Queue::fake([CheckWalletBalance::class, SendOutboundInboxMessage::class]);
    setWalletBalanceThroughLedger($this->wallet, 14_000);

    expect(fn () => ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!'))
        ->toThrow(ValidationException::class, __('inbox.errors.insufficient_balance'));

    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound)->exists())->toBeFalse()
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(14_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
    Http::assertNothingSent();
});

test('the balance check prices a reply with a link', function (): void {
    Queue::fake([CheckWalletBalance::class, SendOutboundInboxMessage::class]);
    setWalletBalanceThroughLedger($this->wallet, 100_000);

    expect(fn () => ReplyToInboxMessage::execute($this->parent, $this->user, 'See https://trypost.it'))
        ->toThrow(ValidationException::class, __('inbox.errors.insufficient_balance'));

    ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!');

    Queue::assertPushed(SendOutboundInboxMessage::class, 1);
    expect(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(100_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('without balance the direct message is refused before it is queued', function (): void {
    Http::fake();
    Queue::fake([CheckWalletBalance::class, SendOutboundInboxMessage::class]);
    setWalletBalanceThroughLedger($this->wallet, 0);

    expect(fn () => SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello'))
        ->toThrow(ValidationException::class, __('inbox.errors.insufficient_balance'));

    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound)->exists())->toBeFalse()
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
});

test('a balance spent after queuing fails the reply without sending it', function (): void {
    Http::fake();
    $reply = xInboxSending($this->parent, 'Thanks!');
    setWalletBalanceThroughLedger($this->wallet, 0);

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::InsufficientBalance)
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('with the wallet off a reply is sent and nothing is charged', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->account->forceFill(['x_inbox_enabled_at' => null])->save();
    Http::fake([$this->tweetsUrl => Http::response(['data' => ['id' => '780', 'text' => 'Thanks!']], 201)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with the inbox off a reply and a direct message are refused before they are queued', function (): void {
    Http::fake();
    Queue::fake([CheckWalletBalance::class, SendOutboundInboxMessage::class]);
    $this->account->forceFill(['x_inbox_enabled_at' => null])->save();

    expect(fn () => ReplyToInboxMessage::execute($this->parent->fresh(), $this->user, 'Thanks!'))
        ->toThrow(ValidationException::class, __('inbox.errors.inbox_off'));
    expect(fn () => SendInboxDirectMessage::execute($this->directMessages->fresh(), $this->user, 'Hello'))
        ->toThrow(ValidationException::class, __('inbox.errors.inbox_off'));

    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound)->exists())->toBeFalse()
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
});

test('a reply queued before the inbox was disabled is neither charged nor sent', function (): void {
    Http::fake();
    $reply = xInboxSending($this->parent, 'Thanks!');
    $this->account->forceFill(['x_inbox_enabled_at' => null])->save();

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->delivery_error)->toBe(DeliveryError::InboxOff)
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('a reply failed for balance is retried only once the balance covers it', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['data' => ['id' => '781', 'text' => 'Thanks!']], 201)]);
    $reply = xInboxSending($this->parent, 'Thanks!');
    setWalletBalanceThroughLedger($this->wallet, 0);
    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect(fn () => RetryOutboundInboxMessage::execute($reply->fresh(), $this->user))
        ->toThrow(ValidationException::class, __('inbox.errors.insufficient_balance'));
    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::InsufficientBalance);

    fundWalletThroughLedger($this->wallet, 15_000);
    RetryOutboundInboxMessage::execute($reply->fresh(), $this->user);

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and(walletCharges()->sole()->amount_micros)->toBe(-15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a reply with a link failed for balance is retried only once the balance covers the link price', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['data' => ['id' => '781', 'text' => 'See https://trypost.it']], 201)]);
    $reply = xInboxSending($this->parent, 'See https://trypost.it');
    setWalletBalanceThroughLedger($this->wallet, 0);
    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();
    fundWalletThroughLedger($this->wallet, 15_000);

    expect(fn () => RetryOutboundInboxMessage::execute($reply->fresh(), $this->user))
        ->toThrow(ValidationException::class, __('inbox.errors.insufficient_balance'));
    expect($reply->fresh()->delivery_error)->toBe(DeliveryError::InsufficientBalance);

    fundWalletThroughLedger($this->wallet, 185_000);
    RetryOutboundInboxMessage::execute($reply->fresh(), $this->user);

    $charge = walletCharges()->sole();
    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($charge->operation)->toBe(Operation::XPostCreateWithLink)
        ->and($charge->amount_micros)->toBe(-200_000)
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

function xInboxDirectMessageSending(InboxConversation $conversation, string $text): InboxMessage
{
    return InboxMessage::query()->create([
        'inbox_conversation_id' => $conversation->id,
        'social_account_id' => $conversation->social_account_id,
        'direction' => MessageDirection::Outbound,
        'origin' => Origin::TryPost,
        'delivery_status' => DeliveryStatus::Sending,
        'author_platform_id' => '1',
        'body' => $text,
        'platform_created_at' => now(),
    ]);
}

test('a refused direct message is refunded and can be retried', function (): void {
    Http::fake([$this->directMessageUrl => Http::response(['title' => 'Invalid Request', 'type' => 'https://api.x.com/2/problems/invalid-request'], 400)]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    $charge = walletCharges()->sole();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Failed)
        ->and($charge->operation)->toBe(Operation::XDirectMessageCreate)
        ->and($charge->settled_at)->not->toBeNull()
        ->and(walletRefunds()->sole()->refunded_transaction_id)->toBe($charge->id)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(InboxMessageResource::make($message)->resolve(HttpRequest::create('/'))['can_retry'])->toBeTrue()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message that never reached X is refunded and its retry pays a second attempt', function (): void {
    $reachesX = false;
    Http::fake([$this->directMessageUrl => function () use (&$reachesX) {
        if (! $reachesX) {
            throw xInboxNeverSent(CURLE_COULDNT_CONNECT);
        }

        return Http::response(['data' => ['dm_conversation_id' => '1-9', 'dm_event_id' => '803']], 201);
    }]);

    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'Hello there')->fresh();

    expect($message->delivery_error)->toBe(DeliveryError::Failed)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000);

    $reachesX = true;
    RetryOutboundInboxMessage::execute($message, $this->user);

    $charges = walletCharges();
    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($charges)->toHaveCount(2)
        ->and($charges->pluck('operation')->unique()->all())->toBe([Operation::XDirectMessageCreate])
        ->and($charges->last()->attempt)->toBe(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a balance spent after queuing fails the direct message without sending it', function (): void {
    Http::fake();
    $message = xInboxDirectMessageSending($this->directMessages, 'Hello there');
    setWalletBalanceThroughLedger($this->wallet, 0);

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::in($message->conversation)))->handle();

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe(DeliveryError::InsufficientBalance)
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('a write x refuses with 401 is refunded and expires the channel', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['title' => 'Unauthorized'], 401)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($this->account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a write x limits is refunded and sending it later pays a new attempt', function (): void {
    Sleep::fake();
    $limited = ['x-rate-limit-reset' => (string) now()->addMinutes(15)->getTimestamp()];
    Http::fake([$this->tweetsUrl => Http::sequence()
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['data' => ['id' => '782', 'text' => 'Thanks!']], 201)]);

    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();

    expect($reply->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and(walletRefunds()->sole()->amount_micros)->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000);

    RetryOutboundInboxMessage::execute($reply, $this->user);

    $charges = walletCharges();
    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($charges)->toHaveCount(2)
        ->and($charges->last()->attempt)->toBe(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a failed reply is not retried once the inbox is disabled', function (): void {
    Http::fake([$this->tweetsUrl => Http::response(['title' => 'Invalid Request', 'type' => 'https://api.x.com/2/problems/invalid-request'], 400)]);
    $reply = ReplyToInboxMessage::execute($this->parent, $this->user, 'Thanks!')->fresh();
    $this->account->forceFill(['x_inbox_enabled_at' => null])->save();

    expect(fn () => RetryOutboundInboxMessage::execute($reply, $this->user))
        ->toThrow(ValidationException::class, __('inbox.errors.inbox_off'));

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and(walletCharges())->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a failed direct message with a link is retried at the direct message price', function (): void {
    Http::fake([$this->directMessageUrl => Http::sequence()
        ->push(['title' => 'Invalid Request', 'type' => 'https://api.x.com/2/problems/invalid-request'], 400)
        ->push(['data' => ['dm_conversation_id' => '1-9', 'dm_event_id' => '804']], 201)]);
    $message = SendInboxDirectMessage::execute($this->directMessages, $this->user, 'See https://trypost.it')->fresh();
    setWalletBalanceThroughLedger($this->wallet, 15_000);

    RetryOutboundInboxMessage::execute($message, $this->user);

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and(walletCharges()->pluck('operation')->unique()->all())->toBe([Operation::XDirectMessageCreate])
        ->and(walletCharges()->last()->amount_micros)->toBe(-15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a send that went out but could not be stored is unconfirmed and cannot be retried', function (Closure $sending, string $path, array $answer): void {
    Exceptions::fake();
    Http::fake([config('trypost.platforms.x.api').$path => Http::response($answer, 201)]);
    $message = $sending($this);
    InboxMessage::saving(function (InboxMessage $saving): void {
        if ($saving->delivery_status === DeliveryStatus::Sent) {
            throw new RuntimeException('The database went away.');
        }
    });

    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    $message->refresh();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($message->canRetry())->toBeFalse()
        ->and(walletCharges()->sole()->amount_micros)->toBe(-15_000)
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertReported(RuntimeException::class);
})->with([
    'a reply' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!'), '/tweets', ['data' => ['id' => '777']]],
    'a direct message' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), '/dm_conversations/with/9/messages', ['data' => ['dm_event_id' => '888']]],
]);

test('a send is marked as attempted after it is charged and before it goes out', function (Closure $sending, string $path, array $answer): void {
    $message = $sending($this);
    $attemptedWhenSent = null;
    $chargesWhenSent = null;
    Http::fake([config('trypost.platforms.x.api').$path => function () use ($message, $answer, &$attemptedWhenSent, &$chargesWhenSent) {
        $attemptedWhenSent = $message->fresh()->delivery_attempted_at;
        $chargesWhenSent = walletCharges()->count();

        return Http::response($answer, 201);
    }]);

    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    expect($attemptedWhenSent)->not->toBeNull()
        ->and($chargesWhenSent)->toBe(1)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a reply' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!'), '/tweets', ['data' => ['id' => '777']]],
    'a direct message' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), '/dm_conversations/with/9/messages', ['data' => ['dm_event_id' => '888']]],
]);

test('a send that cannot be marked as attempted is refunded and never goes out', function (): void {
    Exceptions::fake();
    Http::fake();
    $message = xInboxSending($this->parent, 'Thanks!');
    InboxMessage::saving(function (InboxMessage $saving): void {
        if ($saving->delivery_status === DeliveryStatus::Sending && $saving->isDirty('delivery_attempted_at')) {
            throw new RuntimeException('The database went away.');
        }
    });

    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    $message->refresh();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Failed)
        ->and($message->delivery_attempted_at)->toBeNull()
        ->and($message->canRetry())->toBeTrue()
        ->and(walletCharges()->sole()->amount_micros)->toBe(-15_000)
        ->and(walletRefundedMicros())->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

function closeXReplyWindow(): void
{
    app()->instance(XInboxDriver::class, new class(app(XConversationRoots::class)) extends XInboxDriver
    {
        public function hasReplyWindow(): bool
        {
            return true;
        }

        public function replyWindowEndsAt(?CarbonImmutable $lastInboundAt): ?CarbonImmutable
        {
            return now()->subMinute()->toImmutable();
        }
    });
}

test('a send refused before it goes out is not marked as attempted and can be retried', function (Closure $sending, Closure $refuse, DeliveryError $error): void {
    Http::fake();
    $message = $sending($this);
    $refuse($this);

    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    $message->refresh();
    expect($message->delivery_attempted_at)->toBeNull()
        ->and($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe($error)
        ->and($message->canRetry())->toBeTrue()
        ->and(walletCharges())->toBeEmpty()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
})->with([
    'a reply with the inbox off' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!'), fn (object $test) => $test->account->forceFill(['x_inbox_enabled_at' => null])->save(), DeliveryError::InboxOff],
    'a direct message with the inbox off' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), fn (object $test) => $test->account->forceFill(['x_inbox_enabled_at' => null])->save(), DeliveryError::InboxOff],
    'a reply the balance cannot cover' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!'), fn (object $test) => setWalletBalanceThroughLedger($test->wallet, 1_000), DeliveryError::InsufficientBalance],
    'a direct message the balance cannot cover' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), fn (object $test) => setWalletBalanceThroughLedger($test->wallet, 1_000), DeliveryError::InsufficientBalance],
    'a direct message with messages switched off' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), fn () => enableInboxOnlyFor(Platform::X, InboxTab::Comments, InboxTab::Mentions), DeliveryError::MessagesUnavailable],
    'a direct message whose reply window closed' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), fn () => closeXReplyWindow(), DeliveryError::WindowClosed],
]);

test('a send whose worker died after it went out is unconfirmed and cannot be retried', function (Closure $sending): void {
    $message = $sending($this);
    $message->forceFill(['delivery_attempted_at' => now()])->save();

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::in($message->conversation)))->failed(new RuntimeException('The worker was killed.'));

    $message->refresh();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Unconfirmed)
        ->and($message->canRetry())->toBeFalse()
        ->and(fn () => RetryOutboundInboxMessage::execute($message, $this->user))->toThrow(ValidationException::class)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a reply' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!')],
    'a direct message' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there')],
]);

test('a retry clears the attempt of the send before it, so a worker dying before the next send leaves it retryable', function (Closure $sending, string $path): void {
    Http::fake([config('trypost.platforms.x.api').$path => Http::response(['title' => 'Invalid Request', 'type' => 'https://api.x.com/2/problems/invalid-request'], 400)]);
    $message = $sending($this);
    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    expect($message->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($message->fresh()->delivery_attempted_at)->not->toBeNull();

    Queue::fake([SendOutboundInboxMessage::class, CheckWalletBalance::class]);
    RetryOutboundInboxMessage::execute($message->fresh(), $this->user);

    expect($message->fresh()->delivery_attempted_at)->toBeNull();

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::in($message->conversation)))->failed(new RuntimeException('The worker was killed.'));

    $message->refresh();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe(DeliveryError::Failed)
        ->and($message->canRetry())->toBeTrue()
        ->and(walletRefunds()->sole()->refunded_transaction_id)->toBe(walletCharges()->sole()->id)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a reply' => [fn (object $test): InboxMessage => xInboxSending($test->parent, 'Thanks!'), '/tweets'],
    'a direct message' => [fn (object $test): InboxMessage => xInboxDirectMessageSending($test->directMessages, 'Hello there'), '/dm_conversations/with/9/messages'],
]);

test('a send whose worker died before it went out can be retried', function (): void {
    $message = xInboxSending($this->parent, 'Thanks!');

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::in($message->conversation)))->failed(new RuntimeException('The worker was killed.'));

    expect($message->fresh()->delivery_error)->toBe(DeliveryError::Failed)
        ->and($message->fresh()->canRetry())->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message to a conversation that names no other participant fails before anything is charged', function (): void {
    $this->directMessages->forceFill([
        'platform_conversation_id' => '500',
        'platform_conversation_hash' => PlatformIdHash::of('500'),
    ])->save();
    Http::fake();
    $message = xInboxDirectMessageSending($this->directMessages, 'Hello there');

    SendOutboundInboxMessage::dispatchSync($message->id, OutboundMessageKind::in($message->conversation));

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe(DeliveryError::MessagesUnavailable)
        ->and(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('an x reply or direct message can only go out through the paid sends that take the attempted mark', function (): void {
    $driver = app(XInboxDriver::class);

    expect($driver)->toBeInstanceOf(PaysPerRequest::class)
        ->not->toBeInstanceOf(SendsReplies::class)
        ->not->toBeInstanceOf(SendsDirectMessages::class)
        ->and(method_exists($driver, 'reply'))->toBeFalse()
        ->and(method_exists($driver, 'sendDirectMessage'))->toBeFalse();
});

function xInboxOwnEcho(ConversationKind $kind, IncomingSubject $subject, ?string $parentId): IncomingMessage
{
    return new IncomingMessage(
        kind: $kind,
        subject: $subject,
        platformMessageId: '801',
        platformParentId: $parentId,
        direction: MessageDirection::Outbound,
        authorPlatformId: '1',
        authorName: 'Brand',
        authorUsername: 'brand',
        authorAvatarUrl: null,
        body: 'Hello there',
        media: [],
        platformUrl: null,
        platformCreatedAt: CarbonImmutable::now(),
    );
}

test('an x send whose echo a poll stored first merges into it and stays paid once', function (string $urlKey, array $answer, Closure $echo, Closure $send): void {
    Http::fake([$this->{$urlKey} => function () use ($echo, $answer) {
        UpsertInboxMessage::execute($this->account, $echo());

        return Http::response($answer, 201);
    }]);

    $sent = $send($this);

    $outbound = InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->sole();
    expect($outbound->platform_message_id)->toBe('801')
        ->and($outbound->origin)->toBe(Origin::TryPost)
        ->and($outbound->sent_by_user_id)->toBe($this->user->id)
        ->and($outbound->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and(InboxMessage::query()->find($sent->id))->toBeNull()
        ->and(walletCharges()->sole()->settled_at)->not->toBeNull()
        ->and(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect(walletRefunds())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'direct message' => [
        'directMessageUrl',
        ['data' => ['dm_conversation_id' => '1-9', 'dm_event_id' => '801']],
        fn (): IncomingMessage => xInboxOwnEcho(ConversationKind::DirectMessage, IncomingSubject::directConversation('1-9', new IncomingParticipant('Fan', 'fan', null), null), null),
        fn ($test): InboxMessage => SendInboxDirectMessage::execute($test->directMessages, $test->user, 'Hello there'),
    ],
    'reply' => [
        'tweetsUrl',
        ['data' => ['id' => '801', 'text' => 'Hello there']],
        fn (): IncomingMessage => xInboxOwnEcho(ConversationKind::Mention, IncomingSubject::channelPostId('500'), '501'),
        fn ($test): InboxMessage => ReplyToInboxMessage::execute($test->parent, $test->user, 'Hello there'),
    ],
]);
