<?php

declare(strict_types=1);

use App\Actions\Inbox\CountOpenInboxMessages;
use App\Actions\Inbox\ListInboxConversations;
use App\Actions\Inbox\ListInboxMessages;
use App\Actions\Inbox\RecountInboxConversation;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->comment = InboxConversation::factory()->create();
    $this->workspace = $this->comment->workspace;
    $this->mention = InboxConversation::factory()->create([
        'social_account_id' => $this->comment->social_account_id,
        'kind' => ConversationKind::Mention,
    ]);
    InboxMessage::factory()->for($this->comment, 'conversation')->create();
    InboxMessage::factory()->for($this->mention, 'conversation')->count(2)->create();
    RecountInboxConversation::execute($this->comment);
    RecountInboxConversation::execute($this->mention);
});

test('each tab lists only its kinds', function (): void {
    $comments = ListInboxConversations::execute($this->workspace, inboxFilters([]), InboxTab::Comments->conversationKinds())->pluck('id')->all();
    $mentions = ListInboxConversations::execute($this->workspace, inboxFilters(['tab' => 'mentions']), InboxTab::Mentions->conversationKinds())->pluck('id')->all();
    $feed = ListInboxMessages::execute($this->workspace, inboxFilters(['tab' => 'mentions']))->pluck('inbox_conversation_id')->unique()->all();

    expect($comments)->toBe([$this->comment->id])
        ->and($mentions)->toBe([$this->mention->id])
        ->and($feed)->toBe([$this->mention->id]);
});

test('counts are per tab and the badge adds them', function (): void {
    expect(CountOpenInboxMessages::inTab($this->workspace, InboxTab::Comments, InboxDateRange::DEFAULT, ChannelSelection::every())['total'])->toBe(1)
        ->and(CountOpenInboxMessages::inTab($this->workspace, InboxTab::Mentions, InboxDateRange::DEFAULT, ChannelSelection::every())['total'])->toBe(2)
        ->and(CountOpenInboxMessages::forSidebar($this->workspace)['total'])->toBe(3);
});

test('the channel filter narrows a tab count', function (): void {
    expect(CountOpenInboxMessages::inTab($this->workspace, InboxTab::Mentions, InboxDateRange::DEFAULT, ChannelSelection::only([$this->comment->social_account_id]))['total'])->toBe(2)
        ->and(CountOpenInboxMessages::inTab($this->workspace, InboxTab::Mentions, InboxDateRange::DEFAULT, ChannelSelection::only([(string) str()->uuid()]))['total'])->toBe(0);
});

test('the sidebar badge counts every tab in one query without loading conversations', function (): void {
    DB::enableQueryLog();

    CountOpenInboxMessages::forSidebar($this->workspace);

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'inbox_conversations')))->toHaveCount(1);
});
