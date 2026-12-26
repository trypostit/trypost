<?php

declare(strict_types=1);

use App\Actions\Inbox\CountOpenInboxMessages;
use App\Actions\Inbox\ListConversationThreads;
use App\Actions\Inbox\ListInboxConversations;
use App\Actions\Inbox\ListInboxMessages;
use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\ShowInboxConversation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->open = InboxConversation::factory()->create(['last_message_at' => now()->subHour()]);
    $this->workspace = $this->open->workspace;
    $account = $this->open->socialAccount;
    InboxMessage::factory()->for($this->open, 'conversation')->create();
    $this->answered = InboxConversation::factory()->create(['social_account_id' => $account->id, 'last_message_at' => now()]);
    InboxMessage::factory()->for($this->answered, 'conversation')->answered()->create();
    RecountInboxConversation::execute($this->open);
    RecountInboxConversation::execute($this->answered);
});

test('unanswered first lists open conversations before newer answered ones', function (): void {
    $ids = ListInboxConversations::execute($this->workspace, inboxFilters([]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($ids)->toBe([$this->open->id, $this->answered->id]);
});

test('the status filter narrows the list', function (StatusFilter $status, string $expected): void {
    $ids = ListInboxConversations::execute($this->workspace, inboxFilters(['status' => $status->value]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($ids)->toBe([$this->{$expected}->id]);
})->with([[StatusFilter::Unanswered, 'open'], [StatusFilter::Answered, 'answered']]);

test('unanswered first lists every open conversation newest first, whatever its open count, before the answered ones', function (): void {
    $busier = InboxConversation::factory()->create(['social_account_id' => $this->open->social_account_id]);
    InboxMessage::factory()->count(11)->for($busier, 'conversation')->create();
    RecountInboxConversation::execute($busier);
    $busier->update(['last_message_at' => now()->subDays(6)]);

    $ids = ListInboxConversations::execute($this->workspace, inboxFilters(['sort' => Sort::UnansweredFirst->value]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($ids)->toBe([$this->open->id, $busier->id, $this->answered->id]);
});

test('newest and oldest order the conversations by their last message', function (Sort $sort, array $expected): void {
    $this->open->update(['last_message_at' => now()->subHour()]);
    $this->answered->update(['last_message_at' => now()]);

    $ids = ListInboxConversations::execute($this->workspace, inboxFilters(['sort' => $sort->value]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($ids)->toBe(array_map(fn (string $name): string => $this->{$name}->id, $expected));
})->with([
    'newest' => [Sort::Newest, ['answered', 'open']],
    'oldest' => [Sort::Oldest, ['open', 'answered']],
]);

test('the resolved filter lists only conversations with a resolved comment', function (): void {
    $resolved = InboxConversation::factory()->create(['social_account_id' => $this->open->social_account_id, 'last_message_at' => now()]);
    InboxMessage::factory()->for($resolved, 'conversation')->resolved()->create();

    $ids = ListInboxConversations::execute($this->workspace, inboxFilters(['status' => StatusFilter::Resolved->value]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($ids)->toBe([$resolved->id]);
});

test('the message list puts comments of open conversations first, or orders them by time', function (Sort $sort, array $expected): void {
    $openComment = InboxMessage::query()->where('inbox_conversation_id', $this->open->id)->sole();
    $answeredComment = InboxMessage::query()->where('inbox_conversation_id', $this->answered->id)->sole();
    $openComment->update(['platform_created_at' => now()->subHours(2)]);
    $answeredComment->update(['platform_created_at' => now()->subHour()]);
    $comments = ['open' => $openComment->id, 'answered' => $answeredComment->id];

    $ids = ListInboxMessages::execute($this->workspace, inboxFilters(['sort' => $sort->value]))->pluck('inbox_messages.id')->all();

    expect($ids)->toBe(array_map(fn (string $name): string => $comments[$name], $expected));
})->with([
    'unanswered first' => [Sort::UnansweredFirst, ['open', 'answered']],
    'newest' => [Sort::Newest, ['answered', 'open']],
    'oldest' => [Sort::Oldest, ['open', 'answered']],
]);

test('the message list lists comments of open conversations newest first, whatever their open count', function (): void {
    $busier = InboxConversation::factory()->create(['social_account_id' => $this->open->social_account_id]);
    $busierComments = InboxMessage::factory()->count(3)->for($busier, 'conversation')->create(['platform_created_at' => now()->subDays(6)]);
    RecountInboxConversation::execute($busier);
    $openComment = InboxMessage::query()->where('inbox_conversation_id', $this->open->id)->sole();
    $answeredComment = InboxMessage::query()->where('inbox_conversation_id', $this->answered->id)->sole();
    $openComment->update(['platform_created_at' => now()->subHour()]);
    $answeredComment->update(['platform_created_at' => now()]);

    $ids = ListInboxMessages::execute($this->workspace, inboxFilters(['sort' => Sort::UnansweredFirst->value]))->pluck('inbox_messages.id')->all();

    expect($ids[0])->toBe($openComment->id)
        ->and(array_slice($ids, 1, 3))->toEqualCanonicalizing($busierComments->pluck('id')->all())
        ->and($ids[4])->toBe($answeredComment->id);
});

test('the page of a comment the filtered list hides is null', function (): void {
    $answeredComment = InboxMessage::query()->where('inbox_conversation_id', $this->answered->id)->sole();
    $openComment = InboxMessage::query()->where('inbox_conversation_id', $this->open->id)->sole();
    $unanswered = inboxFilters(['status' => StatusFilter::Unanswered->value]);

    expect(ListInboxMessages::pageOf($this->workspace, $unanswered, $answeredComment->id))->toBeNull()
        ->and(ListInboxMessages::pageOf($this->workspace, $unanswered, $openComment->id))->toBe(1);
});

test('the page of a comment matches its place in the list in every sort without reading the whole list', function (Sort $sort): void {
    config(['app.pagination.default' => 2]);
    $busier = InboxConversation::factory()->create(['social_account_id' => $this->open->social_account_id]);
    $sameTime = now()->subDays(6)->startOfSecond();
    InboxMessage::factory()->count(3)->for($busier, 'conversation')->create(['platform_created_at' => $sameTime]);
    InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now()->subMinutes(30)]);
    RecountInboxConversation::execute($busier);
    RecountInboxConversation::execute($this->open);
    $filters = inboxFilters(['status' => StatusFilter::All->value, 'sort' => $sort->value]);
    $listed = ListInboxMessages::execute($this->workspace, $filters)->pluck('inbox_messages.id')->values();
    $queries = collect();
    DB::listen(fn (QueryExecuted $query) => $queries->push($query->sql));

    $pages = $listed->map(fn (string $id): ?int => ListInboxMessages::pageOf($this->workspace, $filters, $id))->all();

    expect($listed)->toHaveCount(6)
        ->and($pages)->toBe([1, 1, 2, 2, 3, 3])
        ->and($queries->filter(fn (string $sql): bool => Str::contains(Str::lower($sql), 'count(*)')))->toHaveCount(6);
})->with([Sort::UnansweredFirst, Sort::Newest, Sort::Oldest]);

test('the default range shows the last 7 days and a longer one reaches older conversations', function (): void {
    $old = InboxConversation::factory()->create([
        'social_account_id' => $this->open->social_account_id,
        'last_message_at' => now()->subDays(8),
    ]);

    $all = ListInboxConversations::execute($this->workspace, inboxFilters(['range' => InboxDateRange::Last12Months->value]), InboxTab::Comments->conversationKinds())->pluck('id')->all();
    $week = ListInboxConversations::execute($this->workspace, inboxFilters([]), InboxTab::Comments->conversationKinds())->pluck('id')->all();

    expect($all)->toContain($old->id)
        ->and($week)->not->toContain($old->id)
        ->and($week)->toHaveCount(2);
});

test('the inbox switch off hides every list and count', function (): void {
    setInboxNetworksEnabled(false);

    expect(ListInboxConversations::execute($this->workspace, inboxFilters([]), InboxTab::Comments->conversationKinds())->count())->toBe(0)
        ->and(CountOpenInboxMessages::forSidebar($this->workspace)['total'])->toBe(0);
});

test('another workspace never shows up', function (): void {
    InboxConversation::factory()->create();

    expect(ListInboxConversations::execute($this->workspace, inboxFilters([]), InboxTab::Comments->conversationKinds())->count())->toBe(2);
});

test('the open count is per channel and total', function (): void {
    $counts = CountOpenInboxMessages::forSidebar($this->workspace);

    expect($counts['total'])->toBe(1)
        ->and($counts['channels'])->toBe([$this->open->social_account_id => 1]);
});

test('the message list returns only top-level inbound messages', function (): void {
    $top = InboxMessage::query()->where('inbox_conversation_id', $this->open->id)->first();
    $reply = InboxMessage::factory()->for($this->open, 'conversation')->outbound()->create(['parent_id' => $top->id, 'root_id' => $top->id, 'platform_created_at' => now()->subMinutes(2)]);
    $nested = InboxMessage::factory()->for($this->open, 'conversation')->create(['parent_id' => $reply->id, 'root_id' => $top->id, 'platform_created_at' => now()->subMinute()]);

    $messages = ListInboxMessages::execute($this->workspace, inboxFilters([]))->get();

    expect($messages->pluck('id'))->not->toContain($reply->id)->not->toContain($nested->id)
        ->and($messages)->toHaveCount(2)
        ->and($messages->first()->id)->toBe($top->id)
        ->and($messages->first()->relationLoaded('threadMessages'))->toBeTrue()
        ->and($messages->first()->threadMessages->pluck('id')->all())->toBe([$reply->id, $nested->id])
        ->and($messages->first()->threadMessages->first()->relationLoaded('sentBy'))->toBeTrue();
});

test('showing a conversation loads its channel and replied count, not its messages', function (): void {
    $shown = ShowInboxConversation::execute($this->open);

    expect($shown->relationLoaded('socialAccount'))->toBeTrue()
        ->and($shown->relationLoaded('messages'))->toBeFalse()
        ->and($shown->answered_count)->toBe(0);
});

test('a conversation pages its top-level comments newest first with their reply trees', function (): void {
    config()->set('app.pagination.default', 2);
    $older = InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now()->subDays(3)]);
    $reply = InboxMessage::factory()->for($this->open, 'conversation')->create(['parent_id' => $older->id, 'root_id' => $older->id, 'platform_created_at' => now()->subDays(2)]);
    $newest = InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now()->subMinute()]);

    $first = ListConversationThreads::execute($this->open)->paginate(2, pageName: ListConversationThreads::PAGE_NAME);
    $second = ListConversationThreads::execute($this->open)->paginate(2, pageName: ListConversationThreads::PAGE_NAME, page: 2);

    expect($first->total())->toBe(3)
        ->and(collect($first->items())->first()->id)->toBe($newest->id)
        ->and(collect($second->items())->pluck('id')->all())->toBe([$older->id])
        ->and(collect($second->items())->first()->threadMessages->pluck('id')->all())->toBe([$reply->id]);
});

test('a message the network removed is never listed, in a conversation or the message list', function (): void {
    $standing = InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now()->subMinutes(30)]);
    $reply = InboxMessage::factory()->for($this->open, 'conversation')->outbound()->create(['parent_id' => $standing->id, 'root_id' => $standing->id, 'removed_at' => now()]);
    $removed = InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now(), 'removed_at' => now()]);

    $threads = ListConversationThreads::execute($this->open)->get();
    $list = ListInboxMessages::execute($this->workspace, inboxFilters([]))->get();

    expect($threads->pluck('id'))->not->toContain($removed->id)
        ->and($threads->firstWhere('id', $standing->id)->threadMessages->pluck('id'))->not->toContain($reply->id)
        ->and($list->pluck('id'))->not->toContain($removed->id)
        ->and($list->firstWhere('id', $standing->id)->threadMessages->pluck('id'))->not->toContain($reply->id)
        ->and(ListConversationThreads::pageOf($this->open, $standing->id))->toBe(1);
});

test('by post leaves reviews to the list view', function (): void {
    $review = InboxConversation::factory()->create([
        'social_account_id' => SocialAccount::factory()->googleBusiness()->for($this->workspace)->create(),
        'kind' => ConversationKind::Review,
        'last_message_at' => now(),
    ]);
    $filters = inboxFilters([]);

    expect(ListInboxConversations::execute($this->workspace, $filters, [ConversationKind::Comment])->pluck('id'))->not->toContain($review->id)
        ->and(ListInboxConversations::execute($this->workspace, $filters, $filters->tab->conversationKinds())->pluck('id'))->toContain($review->id);
});

test('the message list finds an open follow-up under an answered comment', function (): void {
    $answered = InboxMessage::query()->where('inbox_conversation_id', $this->answered->id)->sole();
    InboxMessage::factory()->for($this->answered, 'conversation')->create(['parent_id' => $answered->id, 'root_id' => $answered->id, 'platform_created_at' => now()]);

    $unanswered = ListInboxMessages::execute($this->workspace, inboxFilters(['status' => StatusFilter::Unanswered->value]))->pluck('id')->all();

    expect($unanswered)->toContain($answered->id)->toHaveCount(2);
});

test('the message list status and range filters match the comment or a message under it', function (StatusFilter $status, array $followUp): void {
    $root = InboxMessage::factory()->for($this->open, 'conversation')->create(['platform_created_at' => now()->subDays(20)]);
    InboxMessage::factory()->for($this->open, 'conversation')->create([...$followUp, 'parent_id' => $root->id, 'root_id' => $root->id, 'platform_created_at' => now()->subDay()]);

    $filters = inboxFilters(['status' => $status->value, 'range' => InboxDateRange::Last7Days->value]);

    expect(ListInboxMessages::execute($this->workspace, $filters)->pluck('id')->all())->toContain($root->id);
})->with([
    'unanswered' => [StatusFilter::Unanswered, []],
    'answered' => [StatusFilter::Answered, ['answered_at' => now()]],
    'resolved' => [StatusFilter::Resolved, ['resolved_at' => now()]],
    'all' => [StatusFilter::All, []],
]);

test('the message list leaves out a thread with nothing in the range or status', function (): void {
    $root = InboxMessage::factory()->for($this->open, 'conversation')->answered()->create(['platform_created_at' => now()->subDays(20)]);
    InboxMessage::factory()->for($this->open, 'conversation')->answered()->create(['parent_id' => $root->id, 'root_id' => $root->id, 'platform_created_at' => now()->subDays(19)]);

    $week = ListInboxMessages::execute($this->workspace, inboxFilters(['range' => InboxDateRange::Last7Days->value]))->pluck('id')->all();
    $unanswered = ListInboxMessages::execute($this->workspace, inboxFilters(['status' => StatusFilter::Unanswered->value]))->pluck('id')->all();

    expect($week)->not->toContain($root->id)
        ->and($unanswered)->not->toContain($root->id);
});
