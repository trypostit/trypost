<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Exceptions\Social\MastodonPublishException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\MastodonInboxDriver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Queue::fake([SyncInboxAccount::class]);
    Sleep::fake();
    Exceptions::fake();
    $this->travelTo(inboxTime('12:00'));
    $this->account = SocialAccount::factory()->mastodon()->create(['platform_user_id' => '100', 'username' => 'me']);
    $this->instance = $this->account->mastodon_instance;
    $this->since = inboxDay(-30);
    $this->driver = app(MastodonInboxDriver::class);
});

/**
 * @return list<string|null>
 */
function pollMastodonFiveTimes(MastodonInboxDriver $driver, SocialAccount $account, ConversationKind $kind, ?string $cursor, CarbonImmutable $since): array
{
    $cursors = [];

    foreach (range(1, 5) as $poll) {
        $cursor = $driver->poll($account, $kind, $cursor, $since)->cursor;
        $cursors[] = $cursor;
    }

    return $cursors;
}

test('a thread that keeps failing is dropped from the comment backlog after five polls and reported once', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/notifications*" => Http::response([]),
        "{$this->instance}/api/v1/accounts/100/statuses*" => Http::response([]),
        "{$this->instance}/api/v1/statuses/broken/context" => Http::response(['error' => 'Unprocessable'], 422),
    ]);

    $cursors = pollMastodonFiveTimes($this->driver, $this->account, ConversationKind::Comment, json_encode(['notifications' => null, 'statuses' => null, 'backlog' => ['broken']]), $this->since);

    expect(json_decode((string) $cursors[3], true)['backlog'])->toBe(['broken'])
        ->and(json_decode((string) $cursors[3], true)['attempts'])->toBe(['broken' => 4])
        ->and(json_decode((string) $cursors[4], true)['backlog'])->toBe([]);
    expect(collect(Exceptions::reported())->whereInstanceOf(MastodonPublishException::class))->toHaveCount(1);
});

test('a mention that keeps failing is dropped from the mention backlog after five polls', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/notifications*" => Http::response([]),
        "{$this->instance}/api/v1/accounts/100/statuses*" => Http::response([]),
        "{$this->instance}/api/v1/statuses/broken" => Http::response(['error' => 'down'], 500),
    ]);

    $cursors = pollMastodonFiveTimes($this->driver, $this->account, ConversationKind::Mention, json_encode(['notifications' => null, 'statuses' => null, 'backlog' => ['broken']]), $this->since);

    expect(json_decode((string) $cursors[3], true)['backlog'])->toBe(['broken'])
        ->and(json_decode((string) $cursors[4], true)['backlog'])->toBe([]);
    expect(collect(Exceptions::reported())->whereInstanceOf(MastodonPublishException::class))->toHaveCount(1);
});

test('a direct conversation that keeps failing is skipped and the watermark moves past it after five polls', function (): void {
    Http::fake([
        "{$this->instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-1', 'accounts' => [['id' => '200', 'acct' => 'ana']], 'last_status' => ['id' => 's-1', 'created_at' => inboxTime('11:00')->toIso8601ZuluString('millisecond'), 'visibility' => 'direct']],
        ]),
        "{$this->instance}/api/v1/statuses/s-1/context" => Http::response(['error' => 'down'], 500),
    ]);

    $cursors = pollMastodonFiveTimes($this->driver, $this->account, ConversationKind::DirectMessage, null, $this->since);

    expect(json_decode((string) $cursors[3], true)['attempts'])->toBe(['c-1' => 4])
        ->and(json_decode((string) $cursors[4], true))->toBe(['watermark' => inboxTime('11:00')->toIso8601String()]);
    expect(collect(Exceptions::reported())->whereInstanceOf(MastodonPublishException::class))->toHaveCount(1);
});

test('a lost connection keeps the read for five minutes and counts it, in every poll', function (ConversationKind $kind, Closure $fake, ?string $cursor, string $id): void {
    $this->freezeSecond();
    $fake($this->instance);

    $result = $this->driver->poll($this->account, $kind, $cursor, $this->since);
    $next = json_decode((string) $result->cursor, true);

    expect($result->retryAt->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and($next['attempts'])->toBe([$id => 1])
        ->and(data_get($next, 'backlog', [$id]))->toBe([$id]);
    expect(collect(Exceptions::reported())->whereInstanceOf(ConnectionException::class))->toBeEmpty();
})->with([
    'comments' => [ConversationKind::Comment, fn (string $instance) => Http::fake([
        "{$instance}/api/v1/notifications*" => Http::response([]),
        "{$instance}/api/v1/accounts/100/statuses*" => Http::response([]),
        "{$instance}/api/v1/statuses/c1/context" => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]), json_encode(['notifications' => null, 'statuses' => null, 'backlog' => ['c1']]), 'c1'],
    'mentions' => [ConversationKind::Mention, fn (string $instance) => Http::fake([
        "{$instance}/api/v1/notifications*" => Http::response([]),
        "{$instance}/api/v1/accounts/100/statuses*" => Http::response([]),
        "{$instance}/api/v1/statuses/m1" => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]), json_encode(['notifications' => null, 'statuses' => null, 'backlog' => ['m1']]), 'm1'],
    'direct messages' => [ConversationKind::DirectMessage, fn (string $instance) => Http::fake([
        "{$instance}/api/v1/conversations*" => Http::response([
            ['id' => 'c-1', 'accounts' => [['id' => '200', 'acct' => 'ana']], 'last_status' => ['id' => 's-1', 'created_at' => inboxTime('11:00')->toIso8601ZuluString('millisecond'), 'visibility' => 'direct']],
        ]),
        "{$instance}/api/v1/statuses/s-1/context" => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]), null, 'c-1'],
]);
