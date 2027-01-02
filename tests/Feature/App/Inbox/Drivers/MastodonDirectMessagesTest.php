<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Post\Origin;
use App\Exceptions\Social\MastodonPublishException;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\MastodonInboxDriver;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Queue::fake([SyncInboxAccount::class]);
    Sleep::fake();
    setInboxNetworksEnabled(true);
    $this->travelTo(inboxTime('12:00'));
    $this->account = SocialAccount::factory()->mastodon()->create(['platform_user_id' => '100', 'username' => 'brand']);
    $this->instance = $this->account->mastodon_instance;
    $this->driver = app(MastodonInboxDriver::class);
    $this->status = fn (string $id, string $accountId, string $acct, string $at, string $visibility = 'direct', ?array $mentions = null) => [
        'id' => $id, 'created_at' => $at, 'visibility' => $visibility, 'content' => "<p>Hello from {$acct}</p>",
        'url' => "{$this->instance}/@{$acct}/{$id}", 'in_reply_to_id' => null, 'media_attachments' => [],
        'mentions' => array_map(fn (string $mentioned) => ['id' => $mentioned], $mentions ?? [$accountId === '100' ? '200' : '100']),
        'account' => ['id' => $accountId, 'acct' => $acct, 'display_name' => ucfirst($acct), 'avatar' => "https://cdn.example/{$acct}.png"],
    ];
    $this->conversation = fn (array $attributes = []) => InboxConversation::factory()->for($this->account, 'socialAccount')->create([
        'kind' => ConversationKind::DirectMessage,
        'platform_conversation_id' => 'c-1',
        'platform_conversation_hash' => PlatformIdHash::hash('c-1'),
        'participant_username' => 'ana@example.social',
        ...$attributes,
    ]);
});

test('a 1:1 conversation becomes a direct message conversation with its direct statuses', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-1', 'unread' => true, 'accounts' => [['id' => '200', 'acct' => 'ana@example.social', 'display_name' => 'Ana', 'avatar' => 'https://cdn.example/ana.png']], 'last_status' => ($this->status)('s-2', '100', 'brand', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
            ['id' => 'c-group', 'unread' => false, 'accounts' => [['id' => '201', 'acct' => 'a'], ['id' => '202', 'acct' => 'b']], 'last_status' => ($this->status)('g-1', '201', 'a', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
        ]),
        "{$this->instance}/api/v1/statuses/s-2/context" => Http::response([
            'ancestors' => [($this->status)('p-1', '200', 'ana@example.social', inboxTime('09:00')->toIso8601ZuluString('millisecond'), 'public'), ($this->status)('s-1', '200', 'ana@example.social', inboxTime('10:00')->toIso8601ZuluString('millisecond'))],
            'descendants' => [],
        ]),
    ]);

    $result = $this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30));
    $messages = collect($result->messages)->keyBy('platformMessageId');

    expect($messages->keys()->sort()->values()->all())->toBe(['s-1', 's-2'])
        ->and($messages['s-1']->direction)->toBe(MessageDirection::Inbound)
        ->and($messages['s-2']->direction)->toBe(MessageDirection::Outbound)
        ->and($messages['s-1']->body)->toBe('Hello from ana@example.social')
        ->and($messages['s-1']->subject->platformId)->toBe('c-1')
        ->and($messages['s-1']->subject->participant?->username)->toBe('ana@example.social')
        ->and(json_decode((string) $result->cursor, true))->toBe(['watermark' => inboxTime('11:00')->toIso8601String()]);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'g-1/context'));
});

test('a private mention to several people is skipped', function (): void {
    Http::fake(["{$this->instance}/api/v1/conversations*" => Http::response([
        ['id' => 'c-group', 'unread' => false, 'accounts' => [['id' => '201', 'acct' => 'a'], ['id' => '202', 'acct' => 'b']], 'last_status' => ($this->status)('g-1', '201', 'a', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
    ])]);

    expect($this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30))->messages)->toBe([]);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/context'));
});

test('a rate limit keeps what was read and resumes after it', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-2', 'accounts' => [['id' => '300', 'acct' => 'bo']], 'last_status' => ($this->status)('s-20', '300', 'bo', inboxTime('11:30')->toIso8601ZuluString('millisecond'))],
            ['id' => 'c-1', 'accounts' => [['id' => '200', 'acct' => 'ana']], 'last_status' => ($this->status)('s-10', '200', 'ana', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
        ]),
        "{$this->instance}/api/v1/statuses/s-10/context" => Http::response(['ancestors' => [], 'descendants' => []]),
        "{$this->instance}/api/v1/statuses/s-20/context" => Http::response(['error' => 'Too many requests'], 429),
    ]);

    $result = $this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['s-10'])
        ->and(json_decode((string) $result->cursor, true))->toBe(['watermark' => inboxTime('11:00')->toIso8601String()])
        ->and($result->retryAt)->not->toBeNull();
});

test('a direct message is sent as a direct status that mentions the participant', function (): void {
    Http::fake(["{$this->instance}/api/v1/statuses" => Http::response(['id' => 's-9', 'url' => "{$this->instance}/@brand/s-9", 'created_at' => inboxTime('12:00')->toIso8601ZuluString('millisecond')])]);
    $conversation = ($this->conversation)();
    InboxMessage::factory()->for($conversation, 'conversation')->create(['social_account_id' => $this->account->id, 'platform_message_id' => 's-2', 'platform_message_hash' => PlatformIdHash::hash('s-2'), 'platform_created_at' => now()->subHour()]);

    $text = $this->driver->directMessageText($conversation, 'Thanks!');
    $sent = $this->driver->sendDirectMessage($this->account, $conversation, $text);

    expect($text)->toBe('@ana@example.social Thanks!')
        ->and($this->driver->directMessageText($conversation, '@ana@example.social Thanks!'))->toBe('@ana@example.social Thanks!')
        ->and($sent->platformMessageId)->toBe('s-9');
    Http::assertSent(fn (Request $request) => $request['visibility'] === 'direct' && $request['in_reply_to_id'] === 's-2' && $request['status'] === '@ana@example.social Thanks!');
});

test('a direct status in notifications is not stored as a comment or mention', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/notifications*" => Http::response([
            ['id' => 'n-1', 'type' => 'mention', 'created_at' => inboxTime('10:00')->toIso8601ZuluString('millisecond'), 'account' => ['id' => '200', 'acct' => 'ana@example.social'], 'status' => [...($this->status)('s-1', '200', 'ana@example.social', inboxTime('10:00')->toIso8601ZuluString('millisecond')), 'in_reply_to_id' => 'own-post']],
        ]),
        '*' => Http::response([]),
    ]);

    foreach ([ConversationKind::Comment, ConversationKind::Mention] as $kind) {
        expect($this->driver->poll($this->account, $kind, null, inboxDay(-30))->messages)->toBe([]);
    }
});

test('Mastodon direct messages have no reply window and use the account limit', function (): void {
    expect($this->driver->replyWindowEndsAt(CarbonImmutable::now()))->toBeNull()
        ->and($this->driver->directMessageLimit($this->account)->max)->toBe($this->account->maxContentLength());
});

test('a status of the thread that also reaches someone else is left out', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-1', 'accounts' => [['id' => '200', 'acct' => 'ana@example.social']], 'last_status' => ($this->status)('s-2', '100', 'brand', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
        ]),
        "{$this->instance}/api/v1/statuses/s-2/context" => Http::response([
            'ancestors' => [($this->status)('s-1', '200', 'ana@example.social', inboxTime('10:00')->toIso8601ZuluString('millisecond'), mentions: ['100', '300'])],
            'descendants' => [],
        ]),
    ]);

    $result = $this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['s-2']);
});

test('a direct message gets the participant\'s handle prepended unless the text mentions it whole', function (): void {
    $conversation = ($this->conversation)(['participant_username' => 'ana']);

    expect($this->driver->directMessageText($conversation, 'Hi @anastasia'))->toBe('@ana Hi @anastasia')
        ->and($this->driver->directMessageText($conversation, 'Hi @ana!'))->toBe('Hi @ana!')
        ->and($this->driver->directMessageText($conversation, 'Hi @ana@example.social'))->toBe('@ana Hi @ana@example.social')
        ->and($this->driver->directMessageText($conversation, 'Thanks @ana.'))->toBe('Thanks @ana.');
});

test('a direct message goes in reply to the latest status that was not deleted', function (): void {
    Http::fake(["{$this->instance}/api/v1/statuses" => Http::response(['id' => 's-9', 'created_at' => inboxTime('12:00')->toIso8601ZuluString('millisecond')])]);
    $conversation = ($this->conversation)();
    InboxMessage::factory()->for($conversation, 'conversation')->create(['social_account_id' => $this->account->id, 'platform_message_id' => 's-1', 'platform_message_hash' => PlatformIdHash::hash('s-1'), 'platform_created_at' => now()->subHours(2)]);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['social_account_id' => $this->account->id, 'platform_message_id' => 's-2', 'platform_message_hash' => PlatformIdHash::hash('s-2'), 'platform_created_at' => now()->subHour(), 'removed_at' => now()]);

    $this->driver->sendDirectMessage($this->account, $conversation, '@ana@example.social Hi');

    Http::assertSent(fn (Request $request) => $request['in_reply_to_id'] === 's-1');
});

test('a conversation whose last status is gone moves the watermark past it', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-1', 'accounts' => [['id' => '200', 'acct' => 'ana']], 'last_status' => ($this->status)('s-10', '200', 'ana', inboxTime('11:00')->toIso8601ZuluString('millisecond'))],
        ]),
        "{$this->instance}/api/v1/statuses/s-10/context" => Http::response(['error' => 'Record not found'], 404),
    ]);

    $result = $this->driver->poll($this->account, ConversationKind::DirectMessage, json_encode(['watermark' => inboxTime('10:00')->toIso8601String()]), inboxDay(-30));

    expect($result->messages)->toBe([])
        ->and(json_decode((string) $result->cursor, true))->toBe(['watermark' => inboxTime('11:00')->toIso8601String()]);
});

test('the conversations are paged by the last status, as Mastodon pages them', function (): void {
    $conversation = fn (int $index): array => ['id' => "c-{$index}", 'accounts' => [['id' => "2{$index}", 'acct' => "fan{$index}"]], 'last_status' => ($this->status)("s-{$index}", "2{$index}", "fan{$index}", now()->subMinutes($index)->toIso8601ZuluString())];
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::sequence()
            ->push(collect(range(1, 40))->map($conversation)->all())
            ->push([]),
        "{$this->instance}/api/v1/statuses/*/context" => Http::response(['ancestors' => [], 'descendants' => []]),
    ]);

    $this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api/v1/conversations') && str_contains($request->url(), 'max_id=s-40'));
});

test('a direct message and a reply are keyed by the message sent, so two identical ones stay two', function (): void {
    subscribeAccount($this->account->workspace->account);
    $this->account->update(['scopes' => SocialAccount::factory()->mastodon()->withDirectMessageScopes()->make()->scopes]);
    $conversation = ($this->conversation)();
    $parent = InboxMessage::factory()->for($conversation, 'conversation')->create(['social_account_id' => $this->account->id, 'platform_message_id' => 's-2', 'platform_message_hash' => PlatformIdHash::hash('s-2'), 'platform_created_at' => now()->subHour()]);
    $sending = fn (?InboxMessage $replyTo): InboxMessage => InboxMessage::query()->create([
        'inbox_conversation_id' => $conversation->id,
        'social_account_id' => $this->account->id,
        'parent_id' => $replyTo?->id,
        'root_id' => $replyTo?->id,
        'direction' => MessageDirection::Outbound,
        'origin' => Origin::TryPost,
        'delivery_status' => DeliveryStatus::Sending,
        'author_platform_id' => '100',
        'body' => 'Thanks!',
        'platform_created_at' => now(),
    ]);
    $statusId = 0;
    Http::fake(["{$this->instance}/api/v1/statuses" => function () use (&$statusId) {
        $statusId++;

        return Http::response(['id' => "s-sent-{$statusId}", 'url' => "{$this->instance}/@brand/s-sent-{$statusId}", 'created_at' => now()->toIso8601ZuluString()]);
    }]);
    $messages = [$sending(null), $sending(null)];

    foreach ($messages as $message) {
        (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();
    }

    foreach ($messages as $message) {
        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', hash('sha256', $message->id)));
    }
    expect(collect($messages)->map(fn (InboxMessage $message) => $message->fresh()->delivery_status)->unique()->all())->toBe([DeliveryStatus::Sent]);
});

test('a poll reads at most sixty conversations, the oldest first, and the next one resumes after them', function (): void {
    $conversation = fn (int $index): array => ['id' => "c-{$index}", 'accounts' => [['id' => "2{$index}", 'acct' => "fan{$index}"]], 'last_status' => ($this->status)("s-{$index}", "2{$index}", "fan{$index}", now()->subMinutes($index)->toIso8601ZuluString())];
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::sequence()
            ->push(collect(range(1, 40))->map($conversation)->all())
            ->push(collect(range(41, 70))->map($conversation)->all()),
        "{$this->instance}/api/v1/statuses/*/context" => Http::response(['ancestors' => [], 'descendants' => []]),
    ]);

    $result = $this->driver->poll($this->account, ConversationKind::DirectMessage, null, inboxDay(-30));

    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_ends_with($pair[0]->url(), '/context'))->count())->toBe(MastodonInboxDriver::MAX_CONTEXT_CALLS)
        ->and(collect($result->messages)->pluck('platformMessageId'))->not->toContain('s-10')
        ->and(collect($result->messages)->pluck('platformMessageId'))->toContain('s-70', 's-11')
        ->and(json_decode((string) $result->cursor, true))->toBe(['watermark' => now()->subMinutes(11)->toIso8601String()]);
});

test('a direct message Mastodon refuses fails', function (): void {
    Http::fake(["{$this->instance}/api/v1/statuses" => Http::response(['error' => 'Validation failed'], 422)]);

    expect(fn () => $this->driver->sendDirectMessage($this->account, ($this->conversation)(), '@ana@example.social Hi'))->toThrow(MastodonPublishException::class);
});

test('a direct message Mastodon answers without a time is dated now', function (): void {
    Http::fake(["{$this->instance}/api/v1/statuses" => Http::response(['id' => 's-9', 'url' => "{$this->instance}/@brand/s-9"])]);

    $sent = $this->driver->sendDirectMessage($this->account, ($this->conversation)(), '@ana@example.social Hi');

    expect($sent->platformCreatedAt->equalTo(now()))->toBeTrue();
    Http::assertSent(fn (Request $request) => blank(data_get($request->data(), 'in_reply_to_id')));
});
