<?php

declare(strict_types=1);

use App\Actions\Inbox\CalculateInboxScore;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\ScoreLevel;
use App\Events\InboxUpdated;
use App\Events\InboxWorkspaceUpdated;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->travelTo(inboxTime('15:00', 2));
    $this->conversation = InboxConversation::factory()->create();
    $this->account = $this->conversation->socialAccount;
    $this->workspace = $this->conversation->workspace;
    $this->user = $this->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);

    $this->comment = function (CarbonImmutable $at, ?CarbonImmutable $answeredAt = null, ?InboxConversation $conversation = null, array $attributes = []): InboxMessage {
        return InboxMessage::factory()->for($conversation ?? $this->conversation, 'conversation')->create([
            'platform_created_at' => $at,
            'answered_at' => $answeredAt,
            ...$attributes,
        ]);
    };
});

test('without comments in the last 7 days there is no score', function (): void {
    ($this->comment)(inboxTime('12:00', -6), inboxTime('12:30', -6));

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT))->toMatchArray([
        'score' => null,
        'level' => null,
        'response_rate' => null,
        'response_speed' => null,
        'consistency' => null,
        'comments_count' => 0,
        'answered_count' => 0,
    ]);
});

test('a few comments cap the response rate', function (int $comments, int $cap): void {
    foreach (range(1, $comments) as $index) {
        ($this->comment)(inboxTime('10:00', 2), inboxTime('10:30', 2));
    }

    $score = CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT);

    expect($score['response_rate'])->toBe($cap)
        ->and($score['response_speed'])->toBe(100)
        ->and($score['consistency'])->toBe(100)
        ->and($score['score'])->toBe((int) round(0.5 * $cap + 30 + 20));
})->with([
    'one comment' => [1, 20],
    'four comments' => [4, 20],
    'five comments' => [5, 60],
    'nine comments' => [9, 60],
    'ten comments' => [10, 100],
]);

test('the response rate counts answered comments, not resolved ones', function (): void {
    foreach (range(1, 7) as $index) {
        ($this->comment)(inboxTime('10:00', 2), inboxTime('11:00', 2));
    }
    ($this->comment)(inboxTime('10:00', 2), attributes: ['resolved_at' => now()]);
    ($this->comment)(inboxTime('10:00', 2));
    ($this->comment)(inboxTime('10:00', 2));

    $score = CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT);

    expect($score)->toMatchArray([
        'comments_count' => 10,
        'answered_count' => 7,
        'response_rate' => 70,
        'response_speed' => 100,
        'consistency' => 100,
        'score' => 85,
        'level' => ScoreLevel::CommunityChampion->value,
    ]);
});

test('response speed is full within 2 hours and falls to nothing at 48 hours', function (int $seconds, float $expected): void {
    expect(CalculateInboxScore::speedOf($seconds))->toEqualWithDelta($expected, 0.001);
})->with([
    'instant' => [0, 100.0],
    'two hours' => [7200, 100.0],
    'twenty five hours' => [25 * 3600, 50.0],
    'forty eight hours' => [48 * 3600, 0.0],
    'three days' => [72 * 3600, 0.0],
]);

test('response speed averages the first reply of every answered comment', function (): void {
    ($this->comment)(inboxTime('10:00'), inboxTime('11:00'));
    ($this->comment)(inboxTime('10:00'), inboxTime('11:00', 1));
    ($this->comment)(inboxTime('10:00', -3), inboxTime('10:00'));
    ($this->comment)(inboxTime('10:00'));

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['response_speed'])->toBe(50);
});

test('consistency is the share of days with comments that got a reply that day', function (): void {
    ($this->comment)(inboxTime('09:00', -4), inboxTime('10:00', -4));
    ($this->comment)(inboxTime('09:00', -3), inboxTime('10:00', -2));
    ($this->comment)(inboxTime('09:00', -1));
    ($this->comment)(inboxTime('09:00', 2), inboxTime('09:10', 2));

    $score = CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT);

    expect($score['consistency'])->toBe(50)
        ->and($score['comments_count'])->toBe(4)
        ->and($score['answered_count'])->toBe(3);
});

test('reviews count while mentions, direct messages, our own messages and removed comments do not', function (): void {
    $review = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Review]);
    $mention = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Mention]);
    $direct = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::DirectMessage]);

    ($this->comment)(inboxTime('10:00', 2), inboxTime('10:05', 2));
    ($this->comment)(inboxTime('10:00', 2), conversation: $review);
    ($this->comment)(inboxTime('10:00', 2), conversation: $mention);
    ($this->comment)(inboxTime('10:00', 2), conversation: $direct);
    InboxMessage::factory()->for($this->conversation, 'conversation')->outbound()->create(['platform_created_at' => now()->subHour()]);
    ($this->comment)(inboxTime('10:00', 2), attributes: ['removed_at' => now()]);

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT))->toMatchArray([
        'comments_count' => 2,
        'answered_count' => 1,
    ]);
});

test('the score keeps to the picked channels and to the workspace', function (): void {
    $other = InboxConversation::factory()->create([
        'social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id])->id,
    ]);
    ($this->comment)(inboxTime('10:00', 2), inboxTime('10:05', 2));
    ($this->comment)(inboxTime('10:00', 2), conversation: $other);
    ($this->comment)(inboxTime('10:00', 2), conversation: InboxConversation::factory()->create());

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['comments_count'])->toBe(2)
        ->and(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::only([$this->account->id]), InboxDateRange::DEFAULT))->toMatchArray(['comments_count' => 1, 'answered_count' => 1])
        ->and(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::only([$other->social_account_id]), InboxDateRange::DEFAULT))->toMatchArray(['comments_count' => 1, 'answered_count' => 0]);
});

test('the window is the last 7 days of the user\'s time zone', function (): void {
    ($this->comment)(inboxTime('02:00', -4), inboxTime('02:30', -4));

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['comments_count'])->toBe(1);

    $this->user->update(['timezone' => 'America/Sao_Paulo']);

    expect(CalculateInboxScore::execute($this->workspace, $this->user->fresh(), ChannelSelection::every(), InboxDateRange::DEFAULT))->toMatchArray([
        'comments_count' => 0,
        'starts_at' => inboxTime('03:00', -4)->toIso8601String(),
        'timezone' => 'America/Sao_Paulo',
    ]);
});

test('consistency follows the days of the user\'s time zone', function (): void {
    ($this->comment)(inboxTime('23:00', 1), inboxTime('01:00', 2));

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['consistency'])->toBe(0);

    $this->user->update(['timezone' => 'America/Sao_Paulo']);

    expect(CalculateInboxScore::execute($this->workspace, $this->user->fresh(), ChannelSelection::every(), InboxDateRange::DEFAULT)['consistency'])->toBe(100);
});

test('the cached score is read again once the inbox changes', function (Closure $change): void {
    ($this->comment)(inboxTime('10:00', 2));

    expect(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['answered_count'])->toBe(0);

    InboxMessage::query()->update(['answered_at' => now()]);

    expect(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['answered_count'])->toBe(0);

    $change->call($this);

    expect(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::DEFAULT)['answered_count'])->toBe(1);
})->with([
    'one conversation' => [fn () => InboxUpdated::dispatch($this->conversation)],
    'the whole workspace' => [fn () => InboxWorkspaceUpdated::dispatch($this->workspace->id)],
]);

test('the cached score of one channel or zone is never served for another', function (): void {
    $other = InboxConversation::factory()->create(['social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id])->id]);
    ($this->comment)(inboxTime('10:00', 2), inboxTime('10:05', 2));
    ($this->comment)(inboxTime('10:00', 2), null, $other);
    ($this->comment)(inboxTime('11:00', 2), null, $other);

    expect(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::only([$this->account->id]), InboxDateRange::DEFAULT)['comments_count'])->toBe(1)
        ->and(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::only([$other->social_account_id]), InboxDateRange::DEFAULT)['comments_count'])->toBe(2);

    $this->user->update(['timezone' => 'Pacific/Kiritimati']);

    expect(CalculateInboxScore::cached($this->workspace, $this->user->fresh(), ChannelSelection::only([$this->account->id]), InboxDateRange::DEFAULT)['timezone'])->toBe('Pacific/Kiritimati');
});

test('a longer period scores the comments the last 7 days leave out', function (): void {
    ($this->comment)(inboxTime('10:00', -18), inboxTime('10:30', -18));

    expect(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::Last7Days))->toMatchArray(['score' => null, 'comments_count' => 0, 'range' => '7d', 'window_days' => 7])
        ->and(CalculateInboxScore::execute($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::Last30Days))->toMatchArray(['comments_count' => 1, 'answered_count' => 1, 'consistency' => 100, 'range' => '30d', 'window_days' => 30]);
});

test('the cached score of one period is never served for another', function (): void {
    ($this->comment)(inboxTime('10:00', -18));

    expect(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::Last7Days)['comments_count'])->toBe(0)
        ->and(CalculateInboxScore::cached($this->workspace, $this->user, ChannelSelection::every(), InboxDateRange::Last30Days)['comments_count'])->toBe(1);
});

test('the inbox page defers the score of the channels in the filter', function (): void {
    ($this->comment)(inboxTime('10:00', 2), inboxTime('10:05', 2));
    $other = InboxConversation::factory()->create([
        'social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id])->id,
    ]);
    ($this->comment)(inboxTime('10:00', 2), conversation: $other);

    $this->actingAs($this->user)->get(route('app.inbox.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('inboxScore')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('inboxScore.comments_count', 2)
                ->where('inboxScore.score', 60)
                ->where('inboxScore.level', ScoreLevel::ReplyingRegularly->value)));

    $this->actingAs($this->user)->get(route('app.inbox.list.index', ['channels' => [$other->social_account_id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('inboxScore.comments_count', 1)
                ->where('inboxScore.answered_count', 0)
                ->where('inboxScore.score', 0)));
});

test('the api returns the score and refuses a channel of another workspace', function (): void {
    ['user' => $user, 'workspace' => $workspace, 'token' => $token] = parityContext();
    $user->update(['timezone' => 'UTC']);
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $workspace->id])->id,
    ]);
    ($this->comment)(inboxTime('10:00', 2), inboxTime('10:05', 2), $conversation);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.score.show'))
        ->assertOk()
        ->assertJsonPath('comments_count', 1)
        ->assertJsonPath('response_rate', 20)
        ->assertJsonPath('score', 60)
        ->assertJsonPath('level', ScoreLevel::ReplyingRegularly->value)
        ->assertJsonPath('window_days', 7);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.score.show', ['channels' => [$this->account->id]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channels.0');

    useInboxFeatureClass();
    setInboxNetworksEnabled(false);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.score.show'))->assertForbidden();
});
