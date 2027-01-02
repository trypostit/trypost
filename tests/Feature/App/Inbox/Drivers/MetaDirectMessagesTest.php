<?php

declare(strict_types=1);

use App\Actions\Inbox\SendInboxDirectMessage;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\IncomingMedia;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Inbox\SyncOutcome;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Social\FacebookPublishException;
use App\Exceptions\Social\InstagramPublishException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Meta\MetaDirectMessages;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $this->travelTo(inboxTime('12:00'));
    $this->instagram = SocialAccount::factory()->instagram()->create([
        'platform_user_id' => 'app-scoped-1',
        'meta' => ['ig_user_id' => 'ig-me'],
        'token_expires_at' => null,
    ]);
    $this->facebook = SocialAccount::factory()->facebook()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $this->service = app(MetaDirectMessages::class);
    $this->igGraph = config('trypost.platforms.instagram.graph_api');
    $this->fbGraph = config('trypost.platforms.facebook.graph_api');
    $this->conversation = fn (SocialAccount $account, string $participant, array $attributes = []) => InboxConversation::factory()->for($account, 'socialAccount')->create([
        'workspace_id' => $account->workspace_id,
        'kind' => ConversationKind::DirectMessage,
        'platform_conversation_id' => $participant,
        'platform_conversation_hash' => PlatformIdHash::hash($participant),
        ...$attributes,
    ]);
});

test('the Instagram poll reads conversations, their messages and the participant', function (): void {
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => [
            ['id' => 'conv-new', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
            ['id' => 'conv-old', 'updated_time' => inboxTime('11:00', -45)->format('Y-m-d\TH:i:sO')],
        ]]),
        "{$this->igGraph}/conv-new*" => Http::response(['messages' => ['data' => [
            ['id' => 'mid-2', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
            ['id' => 'mid-1', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')],
        ]]]),
        "{$this->igGraph}/mid-1*" => Http::response(['id' => 'mid-1', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'igsid-9', 'username' => 'ana.fan'], 'to' => ['data' => [['id' => 'ig-me', 'username' => 'brand']]], 'message' => 'Do you ship to Lisbon?']),
        "{$this->igGraph}/mid-2*" => Http::response(['id' => 'mid-2', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'ig-me', 'username' => 'brand'], 'to' => ['data' => [['id' => 'igsid-9', 'username' => 'ana.fan']]], 'message' => 'We do!']),
        "{$this->igGraph}/igsid-9*" => Http::response(['name' => 'Ana Fan', 'username' => 'ana.fan', 'profile_pic' => 'https://cdn.example/ana.jpg']),
    ]);

    $result = $this->service->poll($this->instagram, null, inboxDay(-30));
    $messages = collect($result->messages)->keyBy('platformMessageId');

    expect($result->messages)->toHaveCount(2)
        ->and($messages['mid-1']->kind)->toBe(ConversationKind::DirectMessage)
        ->and($messages['mid-1']->subject->platformId)->toBe('igsid-9')
        ->and($messages['mid-2']->subject->platformId)->toBe('igsid-9')
        ->and($messages['mid-1']->subject->participant?->name)->toBe('Ana Fan')
        ->and($messages['mid-1']->subject->participant?->avatarUrl)->toBe('https://cdn.example/ana.jpg')
        ->and($messages['mid-1']->direction)->toBe(MessageDirection::Inbound)
        ->and($messages['mid-1']->body)->toBe('Do you ship to Lisbon?')
        ->and($messages['mid-2']->direction)->toBe(MessageDirection::Outbound)
        ->and($result->cursor)->toBe(inboxWatermarkCursor(inboxTime('11:00')));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'conv-old'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/me/conversations') && $request['platform'] === 'instagram');
});

test('the poll stops at the cursor', function (): void {
    Http::fake(["{$this->igGraph}/me/conversations*" => Http::response(['data' => [
        ['id' => 'conv-1', 'updated_time' => inboxTime('09:00')->format('Y-m-d\TH:i:sO')],
    ]])]);

    $result = $this->service->poll($this->instagram, inboxWatermarkCursor(inboxTime('10:00')), inboxDay(-30));

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe(inboxWatermarkCursor(inboxTime('10:00')));
});

test('a Messenger send answers inside the window', function (): void {
    Http::fake(["{$this->fbGraph}/page-1/messages*" => Http::response(['recipient_id' => 'psid-1', 'message_id' => 'm_abc'])]);
    $conversation = ($this->conversation)($this->facebook, 'psid-1', ['last_inbound_at' => now()->subHour()]);

    $sent = $this->service->send($this->facebook, $conversation, 'Hello');

    expect($sent->platformMessageId)->toBe('m_abc');
    Http::assertSent(fn (Request $request) => json_decode($request['recipient'], true) === ['id' => 'psid-1']
        && json_decode($request['message'], true) === ['text' => 'Hello']
        && $request['messaging_type'] === 'RESPONSE'
        && $request['access_token'] === $this->facebook->access_token);
});

test('the window is 24 hours', function (): void {
    expect($this->service->windowEndsAt(inboxTime('10:00'))->toIso8601String())->toBe(inboxTime('10:00', 1)->toIso8601String())
        ->and($this->service->windowEndsAt(null))->toBeNull();
});

test('an Instagram Login send posts the documented body without a messaging type', function (): void {
    Http::fake(["{$this->igGraph}/me/messages*" => Http::response(['recipient_id' => 'igsid-9', 'message_id' => 'mid-9'])]);
    $conversation = ($this->conversation)($this->instagram, 'igsid-9', ['last_inbound_at' => now()->subHour()]);

    expect($this->service->send($this->instagram, $conversation, 'Hello')->platformMessageId)->toBe('mid-9');
    Http::assertSent(fn (Request $request) => json_decode($request['recipient'], true) === ['id' => 'igsid-9'] && ! isset($request['messaging_type']));
});

test('an invalid token is reported as expired', function (): void {
    Http::fake(["{$this->fbGraph}/page-1/messages*" => Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 400)]);
    $conversation = ($this->conversation)($this->facebook, 'psid-1', ['last_inbound_at' => now()]);

    expect(fn () => $this->service->send($this->facebook, $conversation, 'Hello'))->toThrow(TokenExpiredException::class);
});

test('webhook events become direct messages', function (array $message, MessageDirection $direction, bool $removed): void {
    Http::fake(["{$this->igGraph}/igsid-9*" => Http::response(['name' => 'Ana Fan', 'username' => 'ana.fan'])]);
    $isEcho = $direction === MessageDirection::Outbound;

    $incoming = $this->service->parseEvent($this->instagram, [
        'sender' => ['id' => $isEcho ? 'ig-me' : 'igsid-9'],
        'recipient' => ['id' => $isEcho ? 'igsid-9' : 'ig-me'],
        'timestamp' => inboxTime('10:00')->getTimestampMs(),
        'message' => $message,
    ]);

    expect($incoming->direction)->toBe($direction)
        ->and($incoming->subject->platformId)->toBe('igsid-9')
        ->and($incoming->subject->participant?->username)->toBe('ana.fan')
        ->and($incoming->removed)->toBe($removed)
        ->and($incoming->platformCreatedAt->toIso8601String())->toBe(inboxTime('10:00')->toIso8601String());
})->with([
    'inbound' => [['mid' => 'mid-1', 'text' => 'Hi'], MessageDirection::Inbound, false],
    'echo' => [['mid' => 'mid-2', 'text' => 'Hello', 'is_echo' => true], MessageDirection::Outbound, false],
    'deleted' => [['mid' => 'mid-1', 'is_deleted' => true], MessageDirection::Inbound, true],
]);

test('images and videos become media and events without a message are ignored', function (): void {
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => []]),
        "{$this->igGraph}/igsid-9*" => Http::response(['error' => ['code' => 100, 'message' => 'Unsupported']], 400),
    ]);

    $withImage = $this->service->parseEvent($this->instagram, [
        'sender' => ['id' => 'igsid-9'], 'recipient' => ['id' => 'ig-me'], 'timestamp' => 1760608800000,
        'message' => ['mid' => 'mid-3', 'attachments' => [
            ['type' => 'image', 'payload' => ['url' => 'https://cdn.example/a.jpg']],
            ['type' => 'audio', 'payload' => ['url' => 'https://cdn.example/a.mp4']],
        ]],
    ]);
    $read = $this->service->parseEvent($this->instagram, ['sender' => ['id' => 'igsid-9'], 'recipient' => ['id' => 'ig-me'], 'read' => ['mid' => 'mid-1']]);

    expect($withImage->media)->toEqual([IncomingMedia::image('https://cdn.example/a.jpg')])
        ->and($withImage->subject->participant?->name)->toBeNull()
        ->and($read)->toBeNull();
});

test('an Instagram message takes 1000 bytes and a Messenger message 2000 characters', function (): void {
    expect($this->service->limit($this->instagram)->unit)->toBe(ReplyLengthUnit::Bytes)
        ->and($this->service->limit($this->instagram)->max)->toBe(1000)
        ->and($this->service->limit($this->facebook)->unit)->toBe(ReplyLengthUnit::Characters)
        ->and($this->service->limit($this->facebook)->max)->toBe(2000);
});

test('an Instagram account connected through Facebook talks to its Page', function (): void {
    $account = SocialAccount::factory()->instagramFacebook()->create(['platform_user_id' => 'ig-biz', 'meta' => ['page_id' => 'page-7'], 'token_expires_at' => null]);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');
    Http::fake(["{$graph}/page-7/conversations*" => Http::response(['data' => []])]);

    $this->service->poll($account, null, inboxDay(-30));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), "{$graph}/page-7/conversations") && $request['platform'] === 'instagram');
});

test('a Messenger poll reads its messages without the reactions Meta keeps for Instagram', function (): void {
    Http::fake(function (Request $request) {
        return match (true) {
            str_contains($request->url(), '/page-1/conversations') => Http::response(['data' => [['id' => 't_1', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]),
            str_contains($request->url(), '/t_1') => Http::response(['messages' => ['data' => [['id' => 'm_1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]]),
            str_contains($request->url(), '/m_1') && str_contains((string) $request['fields'], 'reactions') => Http::response(['error' => ['code' => 230, 'message' => 'Requires instagram_manage_messages permission to manage the object']], 403),
            str_contains($request->url(), '/m_1') => Http::response(['id' => 'm_1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'psid-1', 'name' => 'Ana Fan'], 'to' => ['data' => [['id' => 'page-1']]], 'message' => 'Do you have a free plan?']),
            default => Http::response(['name' => 'Ana Fan']),
        };
    });

    $result = $this->service->poll($this->facebook, null, inboxDay(-30));

    expect($result->messages)->toHaveCount(1)
        ->and($result->messages[0]->body)->toBe('Do you have a free plan?')
        ->and($result->messages[0]->meta)->not->toHaveKey('reactions');
});

test('a profile Meta did not share is asked again next time', function (): void {
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => []]),
        "{$this->igGraph}/igsid-9*" => Http::sequence()
            ->push(['error' => ['code' => 100, 'message' => 'Unsupported']], 400)
            ->push(['name' => 'Ana Fan', 'username' => 'ana.fan']),
    ]);
    $event = ['sender' => ['id' => 'igsid-9'], 'recipient' => ['id' => 'ig-me'], 'timestamp' => 1760608800000, 'message' => ['mid' => 'mid-1', 'text' => 'Hi']];

    expect($this->service->parseEvent($this->instagram, $event)->subject->participant?->name)->toBeNull()
        ->and($this->service->parseEvent($this->instagram, $event)->subject->participant?->name)->toBe('Ana Fan')
        ->and($this->service->parseEvent($this->instagram, $event)->subject->participant?->name)->toBe('Ana Fan');
    Http::assertSentCount(3);

});

test('a webhook message whose profile Meta does not share takes the name from the conversation', function (): void {
    Http::fake([
        "{$this->fbGraph}/page-1/conversations*" => Http::response(['data' => [['participants' => ['data' => [
            ['id' => 'psid-9', 'name' => 'Vanessa Lozzardo', 'email' => 'psid-9@facebook.com'],
            ['id' => 'page-1', 'name' => 'Acme', 'email' => 'page-1@facebook.com'],
        ]]]]]),
        "{$this->fbGraph}/psid-9*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request']], 400),
    ]);

    $incoming = $this->service->parseEvent($this->facebook, ['sender' => ['id' => 'psid-9'], 'recipient' => ['id' => 'page-1'], 'timestamp' => 1760608800000, 'message' => ['mid' => 'mid-1', 'text' => 'Olá']]);

    expect($incoming->subject->participant?->name)->toBe('Vanessa Lozzardo')
        ->and($incoming->authorName)->toBe('Vanessa Lozzardo')
        ->and($incoming->subject->participant?->avatarUrl)->toBeNull();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), "{$this->fbGraph}/page-1/conversations")
        && $request['user_id'] === 'psid-9' && $request['platform'] === 'messenger');
});

test('a poll stopped at its page budget resumes where it stopped', function (): void {
    $page = fn (int $number, ?string $after) => Http::response([
        'data' => [['id' => "conv-{$number}", 'updated_time' => inboxDay()->setHour(11 - $number)->format('Y-m-d\TH:i:sO')]],
        'paging' => array_filter(['cursors' => ['after' => $after], 'next' => $after ? "https://next/{$after}" : null]),
    ]);
    $sequence = Http::sequence();
    foreach (range(0, 9) as $number) {
        $sequence->pushResponse($page($number, "p{$number}"));
    }
    $sequence->pushResponse($page(10, null));
    Http::fake([
        "{$this->igGraph}/me/conversations*" => $sequence,
        "{$this->igGraph}/conv-*" => Http::response(['messages' => ['data' => []]]),
    ]);

    $first = $this->service->poll($this->instagram, inboxWatermarkCursor(inboxDay(-1)), inboxDay(-30));

    expect(json_decode($first->cursor, true))->toEqual(['watermark' => inboxDay(-1)->toIso8601String(), 'after' => 'p9', 'newest' => inboxTime('11:00')->toIso8601String()]);

    $second = $this->service->poll($this->instagram, $first->cursor, inboxDay(-30));

    expect($second->cursor)->toBe(inboxWatermarkCursor(inboxTime('11:00')));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/me/conversations') && str_contains($request->url(), 'after=p9'));
});

test('group threads are listed but never read', function (): void {
    $member = fn (string $id) => ['id' => $id, 'username' => $id];
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => [
            ['id' => 'conv-group', 'updated_time' => inboxTime('11:30')->format('Y-m-d\TH:i:sO'), 'participants' => ['data' => [$member('ig-me'), $member('igsid-1'), $member('igsid-2')]]],
            ['id' => 'conv-one', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'participants' => ['data' => [$member('ig-me'), $member('igsid-9')]]],
        ]]),
        "{$this->igGraph}/conv-one*" => Http::response(['messages' => ['data' => [['id' => 'mid-1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]]),
        "{$this->igGraph}/mid-1*" => Http::response(['id' => 'mid-1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'igsid-9'], 'to' => ['data' => [['id' => 'ig-me']]], 'message' => 'Hi']),
        "{$this->igGraph}/igsid-9*" => Http::response(['username' => 'ana.fan']),
    ]);

    $result = $this->service->poll($this->instagram, null, inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['mid-1']);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/me/conversations') && str_contains((string) $request['fields'], 'participants'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'conv-group'));
});

test('a channel whose owner turned messages off is marked messages unavailable instead of failing', function (): void {
    Exceptions::fake();
    setInboxNetworksEnabled(true);
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/*' => Http::response(['error' => [
        'message' => '(#200) The account owner has disabled access to instagram direct messages.',
        'type' => 'OAuthException',
        'code' => 200,
        'error_subcode' => 2534041,
    ]], 403)]);
    $account = SocialAccount::factory()->instagramFacebook()->withDirectMessageScopes()->create(['token_expires_at' => null]);

    expect(fn () => $this->service->poll($account, null, inboxDay(-30)))->toThrow(DirectMessagesUnavailableException::class);

    (new SyncInboxAccount($account->id, ConversationKind::DirectMessage))->handle();

    $state = InboxSyncState::query()->where('social_account_id', $account->id)->sole();
    expect($state->last_error)->toBe(DeliveryError::MessagesUnavailable->value)
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->toDateTimeString())->toBe(now()->addMinutes(SyncInboxAccount::pollMinutes($account, ConversationKind::DirectMessage, null))->toDateTimeString());
    Exceptions::assertNothingReported();
});

test('a large inbox stops at the poll budget inside a page and resumes without reading anything twice', function (): void {
    $conversations = collect(range(1, 30))->map(fn (int $number) => ['id' => "conv-{$number}", 'updated_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')]);
    $details = [];
    Http::fake(function (Request $request) use ($conversations, &$details) {
        $this->travel(1)->seconds();
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $node = basename($path);
        $isLastPage = data_get($request->data(), 'after') === 'p2';

        return match (true) {
            str_ends_with($path, '/me/conversations') => Http::response(['data' => $isLastPage ? $conversations->slice(25)->values()->all() : $conversations->take(25)->all(), 'paging' => $isLastPage ? [] : ['cursors' => ['after' => 'p2'], 'next' => 'https://next/p2']]),
            str_starts_with($node, 'conv-') => Http::response(['messages' => ['data' => collect(range(1, 5))->map(fn (int $index) => ['id' => 'mid-'.substr($node, 5)."-{$index}", 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')])->all()]]),
            str_starts_with($node, 'igsid-') => Http::response(['name' => 'Fan', 'username' => $node]),
            default => (function () use ($node, &$details) {
                $details[] = $node;

                return Http::response(['id' => $node, 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'igsid-'.explode('-', $node)[1]], 'to' => ['data' => [['id' => 'ig-me']]], 'message' => "Hi {$node}"]);
            })(),
        };
    });

    $cursor = null;
    $read = [];
    $runs = 0;

    do {
        app()->forgetScopedInstances();
        $startedAt = now();
        $result = $this->service->poll($this->instagram, $cursor, inboxDay(-30));
        $cursor = $result->cursor;
        $read = [...$read, ...collect($result->messages)->pluck('platformMessageId')->all()];
        $runs++;

        expect((int) $startedAt->diffInSeconds(now()))->toBeLessThanOrEqual((int) config('trypost.inbox.poll_budget_seconds') + 2);
    } while ($result->outcome === SyncOutcome::StoppedAtBudget && $runs < 20);

    expect($result->outcome)->not->toBe(SyncOutcome::StoppedAtBudget)
        ->and($runs)->toBeGreaterThan(2)
        ->and($read)->toHaveCount(150)
        ->and(array_unique($read))->toHaveCount(150)
        ->and($details)->toHaveCount(150)
        ->and($cursor)->toBe(inboxWatermarkCursor(inboxTime('10:00')));
});

test('a conversation read earlier in an unfinished page is read again when a new message arrives in it', function (string $updatedTime, array $expectedDetails): void {
    $details = [];
    Http::fake(function (Request $request) use ($updatedTime, &$details) {
        $node = basename((string) parse_url($request->url(), PHP_URL_PATH));

        return match ($node) {
            'conversations' => Http::response(['data' => [['id' => 'conv-1', 'updated_time' => $updatedTime]]]),
            'conv-1' => Http::response(['messages' => ['data' => [
                ['id' => 'mid-new', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
                ['id' => 'mid-old', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')],
            ]]]),
            'igsid-fan' => Http::response(['name' => 'Fan', 'username' => 'fan']),
            default => (function () use ($node, &$details) {
                $details[] = $node;

                return Http::response(['id' => $node, 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'igsid-fan'], 'to' => ['data' => [['id' => 'ig-me']]], 'message' => 'Awesome!']);
            })(),
        };
    });
    $cursor = (string) json_encode(['watermark' => null, 'after' => null, 'newest' => inboxTime('10:00')->toIso8601String(), 'seen' => ['conv-1' => inboxTime('10:00')->toIso8601String()]]);

    $result = $this->service->poll($this->instagram, $cursor, inboxDay(-30));

    expect($details)->toBe($expectedDetails)
        ->and(collect($result->messages)->pluck('platformMessageId')->all())->toBe($expectedDetails);
})->with([
    'a new message' => [inboxTime('11:00')->format('Y-m-d\TH:i:sO'), ['mid-new']],
    'nothing new' => [inboxTime('10:00')->format('Y-m-d\TH:i:sO'), []],
]);

test('a Messenger send Meta refuses or loses ends as its outcome and is never sent again once it may have gone out', function (array $error, int $status, DeliveryError $expected, bool $retryable, int $requests): void {
    setInboxNetworksEnabled(true);
    Sleep::fake();
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class, SendOutboundInboxMessage::class]);
    $page = SocialAccount::factory()->facebook()->withDirectMessageScopes()->create(['platform_user_id' => 'page-9', 'token_expires_at' => null]);
    UpsertInboxMessage::execute($page, incomingDirectMessage('m1', at: inboxTime('11:00'), participant: 'psid-1'));
    $message = SendInboxDirectMessage::execute(InboxConversation::query()->sole(), $page->workspace->owner, 'Thanks!');
    Http::fake(["{$this->fbGraph}/page-9/messages*" => Http::response(filled($error) ? ['error' => $error] : [], $status)]);

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();

    $message->refresh();
    expect($message->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->delivery_error)->toBe($expected)
        ->and($message->canRetry())->toBe($retryable);
    Http::assertSentCount($requests);
})->with([
    'outside the allowed window' => [['code' => 10, 'error_subcode' => 2018278, 'message' => 'This message is sent outside of allowed window.'], 400, DeliveryError::WindowClosed, true, 1],
    'outside the standard window' => [['code' => 10, 'error_subcode' => 2534022, 'message' => 'This message is sent outside of allowed window.'], 400, DeliveryError::WindowClosed, true, 1],
    'person not available' => [['code' => 551, 'error_subcode' => 1545041, 'message' => 'This person isn\'t available right now.'], 400, DeliveryError::Failed, true, 1],
    'rate limited' => [['code' => 4, 'message' => 'Application request limit reached'], 400, DeliveryError::Failed, true, 1],
    'too many requests' => [[], 429, DeliveryError::Failed, true, 3],
    'server error' => [['code' => 2, 'message' => 'Service temporarily unavailable'], 500, DeliveryError::Unconfirmed, false, 1],
    'bad gateway' => [[], 502, DeliveryError::Unconfirmed, false, 1],
]);

test('a direct message is sent with the publishing timeout, not the short poll one', function (): void {
    $timeouts = [];
    Http::fake(["{$this->fbGraph}/page-1/messages*" => function (Request $request, array $options) use (&$timeouts) {
        $timeouts[] = data_get($options, 'timeout');

        return Http::response(['message_id' => 'm_abc']);
    }]);
    $conversation = ($this->conversation)($this->facebook, 'psid-1', ['last_inbound_at' => now()]);

    app(FacebookInboxDriver::class)->sendDirectMessage($this->facebook, $conversation, 'Hello');

    expect($timeouts)->toBe([120]);
});

test('a message Meta refuses as missing fails the whole direct message poll when the page itself no longer reads', function (): void {
    Http::fake(function (Request $request) {
        return match (true) {
            str_contains($request->url(), '/page-1/conversations') => Http::response(['data' => [['id' => 't_1', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]),
            str_contains($request->url(), '/t_1') => Http::response(['messages' => ['data' => [
                ['id' => 'm_2', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
                ['id' => 'm_1', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')],
            ]]]),
            str_contains($request->url(), '/m_2') => Http::response(['id' => 'm_2', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'psid-1', 'name' => 'Ana Fan'], 'to' => ['data' => [['id' => 'page-1']]], 'message' => 'Hello?']),
            str_contains($request->url(), '/m_1') => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request']], 400),
            str_contains($request->url(), '/me?') => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request']], 400),
            default => Http::response(['name' => 'Ana Fan']),
        };
    });

    expect(fn () => $this->service->poll($this->facebook, null, inboxDay(-30)))->toThrow(FacebookPublishException::class);
});

test('a profile read refusing the token fails the poll instead of storing a nameless person', function (): void {
    Http::fake(function (Request $request) {
        return match (true) {
            str_contains($request->url(), '/page-1/conversations') => Http::response(['data' => [['id' => 't_1', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]),
            str_contains($request->url(), '/t_1') => Http::response(['messages' => ['data' => [['id' => 'm_1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]]),
            str_contains($request->url(), '/m_1') => Http::response(['id' => 'm_1', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'psid-1'], 'to' => ['data' => [['id' => 'page-1']]], 'message' => 'Hello?']),
            default => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400),
        };
    });

    expect(fn () => $this->service->poll($this->facebook, null, inboxDay(-30)))->toThrow(TokenExpiredException::class);
});

test('a poll reads only the twenty newest messages of a conversation', function (): void {
    $listed = collect(range(1, 25))->map(fn (int $index): array => ['id' => "m_{$index}", 'created_time' => inboxTime('11:00')->subMinutes($index)->format('Y-m-d\TH:i:sO')])->all();
    Http::fake(function (Request $request) use ($listed) {
        return match (true) {
            str_contains($request->url(), '/page-1/conversations') => Http::response(['data' => [['id' => 't_1', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]]]),
            str_contains($request->url(), '/t_1') => Http::response(['messages' => ['data' => $listed]]),
            filled(Str::match('#/(m_\d+)\?#', $request->url())) => Http::response(['id' => Str::match('#/(m_\d+)\?#', $request->url()), 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'psid-1', 'name' => 'Ana Fan'], 'to' => ['data' => [['id' => 'page-1']]], 'message' => 'Hi']),
            default => Http::response(['name' => 'Ana Fan']),
        };
    });

    $result = $this->service->poll($this->facebook, null, inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->unique()->values()->all())->toBe(collect(range(1, 20))->map(fn (int $index): string => "m_{$index}")->all());
});

test('a poll lists at most ten pages of conversations and says it stopped early', function (): void {
    Http::fake(function (Request $request) {
        $page = (int) Str::after((string) data_get($request->data(), 'after', 'p0'), 'p');

        return match (true) {
            str_contains($request->url(), '/page-1/conversations') => Http::response([
                'data' => [['id' => 't_'.($page + 1), 'updated_time' => inboxTime('11:00')->subMinutes($page)->format('Y-m-d\TH:i:sO')]],
                'paging' => ['cursors' => ['after' => 'p'.($page + 1)], 'next' => 'https://next/p'.($page + 1)],
            ]),
            str_contains($request->url(), '/t_') => Http::response(['messages' => ['data' => []]]),
            default => Http::response(['name' => 'Ana Fan']),
        };
    });

    $result = $this->service->poll($this->facebook, null, inboxDay(-30));

    expect($result->outcome)->toBe(SyncOutcome::StoppedAtBudget);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/page-1/conversations') && data_get($request->data(), 'after') === 'p9');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/page-1/conversations') && data_get($request->data(), 'after') === 'p10');
});

test('a conversation and a message graph no longer shows are skipped while the account itself still reads', function (): void {
    $gone = Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400);
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => [
            ['id' => 'conv-gone', 'updated_time' => inboxTime('11:30')->format('Y-m-d\TH:i:sO')],
            ['id' => 'conv-new', 'updated_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
        ]]),
        "{$this->igGraph}/me?*" => Http::response(['id' => 'ig-me']),
        "{$this->igGraph}/conv-gone*" => $gone,
        "{$this->igGraph}/conv-new*" => Http::response(['messages' => ['data' => [
            ['id' => 'mid-gone', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')],
            ['id' => 'mid-1', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO')],
        ]]]),
        "{$this->igGraph}/mid-gone*" => $gone,
        "{$this->igGraph}/mid-1*" => Http::response(['id' => 'mid-1', 'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO'), 'from' => ['id' => 'igsid-9', 'username' => 'ana.fan'], 'to' => ['data' => [['id' => 'ig-me', 'username' => 'brand']]], 'message' => 'Do you ship to Lisbon?']),
        "{$this->igGraph}/igsid-9*" => Http::response(['name' => 'Ana Fan', 'username' => 'ana.fan']),
    ]);

    $result = $this->service->poll($this->instagram, null, inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['mid-1'])
        ->and($result->cursor)->toBe(inboxWatermarkCursor(inboxTime('11:30')));
});

test('a conversation refused as missing fails the poll when the account itself no longer reads', function (): void {
    $gone = Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400);
    Http::fake([
        "{$this->igGraph}/me/conversations*" => Http::response(['data' => [
            ['id' => 'conv-gone', 'updated_time' => inboxTime('11:30')->format('Y-m-d\TH:i:sO')],
        ]]),
        "{$this->igGraph}/me?*" => $gone,
        "{$this->igGraph}/conv-gone*" => $gone,
    ]);

    expect(fn () => $this->service->poll($this->instagram, null, inboxDay(-30)))->toThrow(InstagramPublishException::class);
});
