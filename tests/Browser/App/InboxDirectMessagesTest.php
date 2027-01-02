<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\SocialAccount\Status;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->account = SocialAccount::factory()->instagram()->create([
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: now()->subHour()));
    $this->conversation = InboxConversation::query()->sole();
    $this->user = $this->account->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->account->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

test('the Messages tab opens from the tab row and answers a direct message', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-tab-messages', inViewport());
    $page->click('@inbox-tab-messages');
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'open'");
    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->assertMissing('@inbox-view-list');

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Thanks for writing!');
    waitForState($page, '@inbox-direct-message-send', inViewport().' && !element.disabled');
    $page->click('@inbox-direct-message-send');

    waitForState($page, '@inbox-direct-message-message[data-direction="outbound"]', "element.dataset.status === 'sending'");
    waitForState($page, '@inbox-direct-message-input', "element.value === ''");
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->value('body'))->toBe('Thanks for writing!');
    Queue::assertPushed(SendOutboundInboxMessage::class);
    $page->assertNoJavaScriptErrors();
});

test('the emoji button opens the picker', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-emoji', inViewport());
    $page->click('@inbox-direct-message-emoji');
    waitForState($page, '[role="dialog"]', inViewport());
    $page->assertNoJavaScriptErrors();
});

test('a message past the byte limit cannot be sent', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitFor($page, '@inbox-direct-message-input');
    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', str_repeat('😀', 300));
    waitForText($page, '@inbox-direct-message-counter', __('inbox.counter.bytes', ['length' => 1200, 'max' => 1000]));
    waitForState($page, '@inbox-direct-message-send', 'element.disabled');
    $page->assertNoJavaScriptErrors();
});

test('a closed window hides the composer', function (): void {
    $this->conversation->forceFill(['last_inbound_at' => now()->subDay()->subMinute()])->save();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'closed'");
    waitForState($page, '@inbox-direct-message-window', inViewport());
    $page->assertMissing('@inbox-direct-message-input')->assertNoJavaScriptErrors();
});

test('a window that runs out while the conversation is open hides the composer and the retry', function (): void {
    $this->conversation->forceFill(['last_inbound_at' => now()->subDay()->addSeconds(10)])->save();
    InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id,
        'delivery_status' => DeliveryStatus::Failed,
        'body' => 'Did this go out?',
        'platform_created_at' => now()->subMinutes(5),
    ]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'open'");
    waitFor($page, '@inbox-direct-message-retry');

    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'closed'");
    $page->assertMissing('@inbox-direct-message-input')
        ->assertMissing('@inbox-direct-message-retry')
        ->assertNoJavaScriptErrors();
});

test('a conversation whose newest message was answered does not read as resolved by an older one', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', at: now()->subMinutes(10)));
    InboxMessage::query()->where('platform_message_id', 'm1')->sole()->forceFill(['resolved_at' => now()->subMinutes(30)])->save();
    InboxMessage::query()->where('platform_message_id', 'm2')->sole()->forceFill(['answered_at' => now()->subMinutes(5)])->save();
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-resolve', inViewport());
    waitForState($page, '@inbox-direct-message-resolve', "element.dataset.resolved !== 'true'");
    $page->assertNoJavaScriptErrors();
});

test('resolve and reopen follow the Messages tab count', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '1'");
    waitForState($page, '@inbox-direct-message-resolve', inViewport());
    $page->click('@inbox-direct-message-resolve');
    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '0'");
    waitForState($page, '@inbox-direct-message-resolve', "element.dataset.resolved === 'true' && !element.disabled");
    $page->click('@inbox-direct-message-resolve');
    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '1'");
    $page->assertNoJavaScriptErrors();

    expect($this->conversation->fresh()->open_count)->toBe(1);
});

test('the bulk menu resolves every message', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitFor($page, '@inbox-bulk-resolve');
    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-all', inViewport());
    $page->assertSeeIn('@inbox-resolve-all', 'Resolve all messages');
    $page->click('@inbox-resolve-all');
    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '0'");
    $page->assertNoJavaScriptErrors();
});

test('older messages load when the thread scrolls up', function (): void {
    config()->set('app.pagination.default', 5);
    collect(range(2, 9))->each(fn (int $minute) => UpsertInboxMessage::execute($this->account, incomingDirectMessage("m{$minute}", at: now()->subMinutes(60 - $minute))));

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitFor($page, '@inbox-direct-message-message');
    $oldest = InboxMessage::query()->where('platform_message_id', 'm1')->value('id');
    onElement($page, '@inbox-direct-message-messages', "element.dispatchEvent(new WheelEvent('wheel', { deltaY: -100 })); element.scrollTo({ top: 0 })");
    waitFor($page, "@inbox-direct-message-message[data-message-id=\"{$oldest}\"]");
    $page->assertNoJavaScriptErrors();
});

test('a scroll the reader did not make keeps the thread on the newest message while older ones load', function (): void {
    config()->set('app.pagination.default', 5);
    collect(range(2, 19))->each(fn (int $minute) => UpsertInboxMessage::execute($this->account, incomingDirectMessage("m{$minute}", at: now()->subMinutes(60 - $minute))));
    $olderPageMessage = InboxMessage::query()->where('platform_message_id', 'm10')->value('id');

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    onElement($page, '@inbox-direct-message-messages', "element.scrollTo({ top: 0 }); element.dispatchEvent(new Event('scroll'))");

    waitFor($page, "@inbox-direct-message-message[data-message-id=\"{$olderPageMessage}\"]");
    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    $page->assertNoJavaScriptErrors();
});

test('a channel that cannot read messages shows the reconnect banner', function (): void {
    $this->account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.message_access', ['name' => '@brand']));
    waitForState($page, "@inbox-reconnect-button-{$this->account->id}", inViewport());
    $page->assertNoJavaScriptErrors();
});

test('beside the conversations list the notice sits at the top of the open conversation', function (): void {
    $this->account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1440, 900);

    waitForState($page, '@inbox-direct-message-pane @inbox-notices', inViewport());
    waitForLayout($page, '@inbox-notices', '@inbox-direct-message-pane', 'a.left > b.left && a.right < b.right && a.top >= b.top');
    $page->assertCount('@inbox-notices', 1)->assertNoJavaScriptErrors();
});

test('on mobile the thread opens full screen and back returns to the list', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(390, 844);

    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    $page->assertMissing('@inbox-direct-message-thread');
    $page->click("@inbox-direct-message-card-{$this->conversation->id}");
    waitForState($page, '@inbox-back', inViewport());
    waitForState($page, '@inbox-direct-message-input', inViewport());
    waitForLayout($page, '@inbox-direct-message-header', '@inbox-direct-message-pane', 'Math.abs(a.top - b.top) <= 1');
    waitForLayout($page, '@inbox-direct-message-header', '@inbox-filters', 'Math.abs(a.left - b.left) <= 1 && Math.abs(a.right - b.right) <= 1');
    waitForLayout($page, '@inbox-direct-message-composer-bar', '@inbox-direct-message-pane', 'Math.abs(a.bottom - b.bottom) <= 1 && a.bottom <= window.innerHeight');
    waitForCondition($page, 'document.scrollingElement.scrollHeight <= window.innerHeight');
    waitForState($page, '@inbox-direct-message-list', 'element.getBoundingClientRect().height === 0');
    $page->click('@inbox-back');
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    $page->assertNoJavaScriptErrors();
});

test('on mobile the tab sheet offers Messages', function (): void {
    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitFor($page, '@inbox-tab-menu');
    $page->click('@inbox-tab-menu');
    waitForState($page, '@inbox-tab-sheet-messages', inViewport());
    $page->click('@inbox-tab-sheet-messages');
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    $page->assertNoJavaScriptErrors();
});

test('a participant picture that no longer loads falls back to the initial', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitFor($page, "@inbox-direct-message-card-{$this->conversation->id}");
    waitForGone($page, "@inbox-direct-message-card-{$this->conversation->id} [data-slot=\"avatar-image\"]");
    $page->assertSeeIn("@inbox-direct-message-card-{$this->conversation->id}", 'AF')->assertNoJavaScriptErrors();
});

test('a conversation the person never wrote in shows the closed window', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('echo-1', MessageDirection::Outbound, now()->subMinutes(5), participant: 'igsid-echo'));
    $echoOnly = InboxConversation::query()->where('platform_conversation_id', 'igsid-echo')->sole();

    $page = visit(route('app.inbox.conversations.show', $echoOnly));

    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'closed'");
    $page->assertMissing('@inbox-direct-message-input')->assertNoJavaScriptErrors();
});

function createSecondDirectConversation(SocialAccount $account): InboxConversation
{
    UpsertInboxMessage::execute($account, incomingDirectMessage('b1', at: now()->subMinutes(10), participant: 'igsid-2'));
    $conversation = InboxConversation::query()->where('platform_conversation_id', 'igsid-2')->sole();
    $conversation->forceFill(['participant_name' => 'Bia Lima', 'participant_username' => 'bia.lima'])->save();

    return $conversation;
}

test('resolving the conversation the index opened keeps that person on screen', function (): void {
    createSecondDirectConversation($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-direct-message-participant', 'Bia Lima');
    waitForState($page, '@inbox-direct-message-resolve', inViewport());
    $page->click('@inbox-direct-message-resolve');
    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '1'");
    waitForState($page, '@inbox-direct-message-resolve', "element.dataset.resolved === 'true' && !element.disabled");

    $page->assertSeeIn('@inbox-direct-message-participant', 'Bia Lima')
        ->assertNoJavaScriptErrors();
});

test('on mobile the bulk menu offers to resolve a conversation only while it is open', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(390, 844);

    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-all', inViewport());
    $page->assertMissing('@inbox-resolve-conversation');
    $page->keys('@inbox-resolve-all', 'Escape');
    waitForGone($page, '[role="menu"]');

    $page->click("@inbox-direct-message-card-{$this->conversation->id}");
    waitForState($page, '@inbox-back', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-conversation', inViewport());
    $page->assertNoJavaScriptErrors();
});

test('a failed message without a stored reason says it could not be sent and tries again', function (): void {
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => null,
        'body' => 'Did this go out?',
        'platform_created_at' => now()->subMinutes(5),
    ]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-failed-reason', inViewport());
    $page->assertSeeIn('@inbox-direct-message-failed-reason', __('inbox.direct_messages.failed', ['network' => 'Instagram']));
    waitForState($page, '@inbox-direct-message-retry', inViewport());
    $page->click('@inbox-direct-message-retry');
    waitForState($page, "[data-message-id=\"{$failed->id}\"]", "element.dataset.status === 'sending'");
    $page->assertNoJavaScriptErrors();

    Queue::assertPushed(SendOutboundInboxMessage::class, fn (SendOutboundInboxMessage $job): bool => $job->messageId === $failed->id);
});

test('the conversation link opens it on the network', function (): void {
    $this->conversation->forceFill(['subject_url' => 'https://trypost.test/inbox'])->save();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-open', inViewport());
    $page->assertAttribute('@inbox-direct-message-open', 'href', 'https://trypost.test/inbox')
        ->assertAttribute('@inbox-direct-message-open', 'target', '_blank');
    $page->click('@inbox-direct-message-open');
    $page->assertPathIs(route('app.inbox.index', absolute: false))->assertNoJavaScriptErrors();
});

test('the Messages tab listens before the first message arrives', function (): void {
    InboxConversation::query()->delete();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-listening', inViewport());
    $page->assertSeeIn('@inbox-listening', __('inbox.direct_messages.listening_title'))
        ->assertSeeIn('@inbox-listening', __('inbox.direct_messages.listening_description', ['days' => config('trypost.inbox.backfill_days')]))
        ->assertVisible('@inbox-listening-illustration-messages')
        ->assertNoJavaScriptErrors();
});

test('the Messages tab asks to reconnect instead of listening when no channel can read messages', function (): void {
    InboxConversation::query()->delete();
    $this->account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-listening-reconnect', __('inbox.direct_messages.waiting_title'));
    $page->assertSeeIn('@inbox-listening-reconnect', __('inbox.listening.waiting_description'))
        ->assertVisible('@inbox-listening-illustration-messages')
        ->assertMissing('@inbox-listening')
        ->assertNoJavaScriptErrors();
});

test('a messages channel that must be reconnected says its messages cannot show', function (): void {
    $this->account->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.messages', ['name' => '@brand']));
    waitForState($page, '@inbox-notices', inViewport());
    $page->assertVisible("@inbox-reconnect-button-{$this->account->id}")
        ->assertMissing('@inbox-direct-message-input')
        ->assertNoJavaScriptErrors();
});

/**
 * @param  list<array{type: string, path: string}>  $media
 * @param  array<string, mixed>  $attributes
 */
function storeDirectMessage(SocialAccount $account, string $id, int $minutesAgo, ?string $body, array $media = [], array $attributes = [], MessageDirection $direction = MessageDirection::Inbound, string $participant = 'igsid-1'): InboxMessage
{
    $message = UpsertInboxMessage::execute($account, incomingDirectMessage($id, $direction, at: now()->subMinutes($minutesAgo), participant: $participant));
    $message->forceFill(['body' => $body, 'media' => $media, ...$attributes])->save();

    return $message;
}

function serveInboxImageFromTestDisk(string $path): string
{
    config()->set('filesystems.disks.inbox_served_test', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/inbox-served'),
        'url' => '/inbox-served-test',
        'throw' => false,
    ]);
    config()->set('filesystems.default', 'inbox_served_test');
    Route::get('inbox-served-test/{path}', fn (string $path) => Storage::response($path))->where('path', '.*');
    Storage::put($path, (string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

    return $path;
}

test('a shared reel with its preview opens the post, and the list names it', function (): void {
    $share = storeDirectMessage($this->account, 'm-share', 5, null, attributes: [
        'content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/reel/abc/', 'title' => 'New drop is live', 'thumbnail_path' => serveInboxImageFromTestDisk('inbox/share.gif'), 'thumbnail_type' => 'image'],
        'reactions' => [['emoji' => '❤', 'user_id' => 'igsid-1']],
    ]);
    $message = "[data-message-id=\"{$share->id}\"]";
    $card = "{$message} [data-testid=\"inbox-direct-message-shared-post\"]";
    $thumbnail = "{$card} [data-testid=\"inbox-direct-message-shared-post-image\"]";
    $preview = "[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $card, inViewport());
    waitForState($page, $thumbnail, 'element.complete && element.naturalWidth > 0');
    waitForText($page, $preview, 'Shared a reel');
    $page->assertAttribute("{$card} [data-testid=\"inbox-direct-message-shared-post-link\"]", 'href', 'https://www.instagram.com/reel/abc/')
        ->assertAttribute("{$card} [data-testid=\"inbox-direct-message-shared-post-link\"]", 'target', '_blank')
        ->assertAttribute($card, 'data-share-kind', 'reel')
        ->assertAttribute($thumbnail, 'src', Storage::url('inbox/share.gif'))
        ->assertVisible("{$card} [data-testid=\"inbox-direct-message-shared-reel-badge\"]")
        ->assertSeeIn($card, 'New drop is live')
        ->assertSeeIn("{$message} [data-testid=\"inbox-direct-message-reactions\"]", '❤')
        ->assertSeeIn($preview, 'Shared a reel')
        ->assertMissing("{$message} [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertNoJavaScriptErrors();
});

test('a share with only its link shows a link card that opens the post', function (): void {
    $share = storeDirectMessage($this->account, 'm-link-only', 10, null, attributes: ['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/reel/abc/']]);
    $card = "[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-shared-post\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $card, inViewport());
    $page->assertVisible($card)
        ->assertSeeIn($card, 'Shared a reel')
        ->assertAttribute("{$card} [data-testid=\"inbox-direct-message-shared-post-link\"]", 'href', 'https://www.instagram.com/reel/abc/')
        ->assertMissing("[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertNoJavaScriptErrors();
});

test('a share without a link and unsupported content read as unavailable on Instagram', function (): void {
    $share = storeDirectMessage($this->account, 'm-no-link', 10, null, attributes: ['content' => ['type' => 'shared_post']]);
    $outbound = storeDirectMessage($this->account, 'm-unsupported-out', 5, null, attributes: ['content' => ['type' => 'unsupported']], direction: MessageDirection::Outbound);
    $preview = "[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, $preview, 'You: Message unavailable');

    foreach ([$share, $outbound] as $message) {
        $bubble = "[data-message-id=\"{$message->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]";
        waitForState($page, $bubble, inViewport());
        $page->assertVisible($bubble)
            ->assertSeeIn($bubble, 'Message unavailable')
            ->assertSeeIn($bubble, 'This content may have been deleted by its owner or hidden by privacy settings.');
    }

    $page->assertPresent("[data-direction=\"outbound\"][data-message-id=\"{$outbound->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertMissing("[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-shared-post\"]")
        ->assertSeeIn($preview, 'You: Message unavailable')
        ->assertNoJavaScriptErrors();
});

test('a story reply shows its label, an image shows in its bubble', function (): void {
    $image = storeDirectMessage($this->account, 'm-image', 10, null, media: [['type' => 'image', 'path' => serveInboxImageFromTestDisk('inbox/image.gif')]]);
    $story = storeDirectMessage($this->account, 'm-story', 5, null, attributes: ['content' => ['type' => 'story_reply', 'url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=1']]);
    $imageElement = "[data-message-id=\"{$image->id}\"] [data-testid=\"inbox-direct-message-media-image\"]";
    $label = "[data-message-id=\"{$story->id}\"] [data-testid=\"inbox-direct-message-story-reply\"]";
    $preview = "[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $imageElement, 'element.complete && element.naturalWidth > 0');
    waitForState($page, $label, inViewport());
    waitForText($page, $preview, 'Replied to your story');
    $page->assertAttribute($imageElement, 'src', Storage::url('inbox/image.gif'))
        ->assertVisible($label)
        ->assertSeeIn($label, 'Replied to your story')
        ->assertSeeIn($preview, 'Replied to your story')
        ->assertMissing("[data-message-id=\"{$image->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertMissing("[data-message-id=\"{$story->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertNoJavaScriptErrors();
});

test('an image in a direct message opens in the media viewer', function (): void {
    $image = storeDirectMessage($this->account, 'm-image-viewer', 10, null, media: [['type' => 'image', 'path' => serveInboxImageFromTestDisk('inbox/viewer.gif')]]);
    $thumbnail = "[data-message-id=\"{$image->id}\"] [data-testid=\"inbox-direct-message-media\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $thumbnail, inViewport());
    $page->click($thumbnail);
    waitForState($page, '@media-lightbox', inViewport());
    $page->assertVisible('@media-lightbox-image')
        ->assertAttribute('@media-lightbox-image', 'src', Storage::url('inbox/viewer.gif'));

    $page->click('@media-lightbox-close');
    waitForGone($page, '@media-lightbox');
    $page->assertMissing('@media-lightbox')->assertNoJavaScriptErrors();
});

test('a Messenger message Meta cannot show reads as expired', function (): void {
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['workspace_id' => $this->account->workspace_id, 'username' => 'brand-page', 'token_expires_at' => null]);
    $page->update(['scopes' => [...$page->scopes, 'pages_messaging']]);
    storeDirectMessage($page, 'm_fb', 0, null, attributes: ['content' => ['type' => 'unsupported']], participant: 'psid-1');
    $conversation = InboxConversation::query()->where('social_account_id', $page->id)->sole();
    $preview = "[data-testid=\"inbox-direct-message-card-{$conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";

    $browser = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($browser, $preview, 'Message expired');
    $browser->assertSeeIn($preview, 'Message expired')
        ->click("@inbox-direct-message-card-{$conversation->id}");
    waitForText($browser, '@inbox-direct-message-unavailable', 'This message is no longer available.');
    waitForState($browser, '@inbox-direct-message-unavailable', inViewport());
    $browser->assertVisible('@inbox-direct-message-unavailable')
        ->assertSeeIn('@inbox-direct-message-unavailable', 'Message expired')
        ->assertSeeIn('@inbox-direct-message-unavailable', 'This message is no longer available.')
        ->assertNoJavaScriptErrors();
});

test('the open button names the network it opens the conversation on', function (): void {
    $this->conversation->forceFill(['subject_url' => 'https://ig.me/m/ana.fan'])->save();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-open', inViewport());
    $page->assertAttribute('@inbox-direct-message-open', 'aria-label', 'Open on Instagram')
        ->assertAttribute('@inbox-direct-message-open', 'href', 'https://ig.me/m/ana.fan')
        ->assertNoJavaScriptErrors();
});

test('on desktop the conversation is a card inset in the pane, its header and composer lines running from one side of the card to the other, and only the messages scrolling', function (): void {
    collect(range(2, 24))->each(fn (int $minute) => UpsertInboxMessage::execute($this->account, incomingDirectMessage("m{$minute}", direction: $minute % 3 === 0 ? MessageDirection::Outbound : MessageDirection::Inbound, at: now()->subMinutes(60 - $minute))));

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitForState($page, '@inbox-direct-message-messages', 'element.scrollHeight > element.clientHeight && element.scrollHeight - element.scrollTop - element.clientHeight < 2');
    $page->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-input', inViewport());
    waitForLayout($page, '@inbox-direct-message-pane', '@inbox-messages', 'Math.abs(a.right - b.right) <= 1 && Math.abs(a.bottom - b.bottom) <= 1');
    waitForLayout($page, '@inbox-direct-message-thread', '@inbox-direct-message-pane', 'a.left - b.left >= 19 && b.right - a.right >= 31 && a.top - b.top >= 15 && b.bottom - a.bottom >= 15');
    waitForLayout($page, '@inbox-direct-message-thread', '@inbox-direct-message-list', 'a.left - b.right >= 19');
    waitForState($page, '@inbox-direct-message-list', "getComputedStyle(element).borderInlineEndWidth === '0px'");
    waitForLayout($page, '@inbox-direct-message-thread', '@inbox-filters', 'a.right <= b.right + 1');
    waitForState($page, '@inbox-direct-message-thread', "getComputedStyle(element).borderTopWidth === '1px' && getComputedStyle(element).boxShadow === 'none'");
    waitForLayout($page, '@inbox-direct-message-messages', '@inbox-direct-message-thread', 'Math.abs(a.left - b.left) <= 1 && Math.abs(a.right - b.right) <= 1');
    waitForLayout($page, '@inbox-direct-message-header', '@inbox-direct-message-thread', 'Math.abs(a.left - b.left) <= 1 && Math.abs(a.right - b.right) <= 1 && Math.abs(a.top - b.top) <= 1');
    waitForLayout($page, '@inbox-direct-message-composer-bar', '@inbox-direct-message-thread', 'Math.abs(a.left - b.left) <= 1 && Math.abs(a.right - b.right) <= 1 && Math.abs(a.bottom - b.bottom) <= 1 && a.bottom <= window.innerHeight');
    waitForLayout($page, '@inbox-direct-message-header', '@inbox-direct-message-messages', 'a.bottom <= b.top + 1');
    waitForLayout($page, '@inbox-direct-message-messages', '@inbox-direct-message-composer-bar', 'a.bottom <= b.top + 1');
    waitForCondition($page, 'document.scrollingElement.scrollHeight <= window.innerHeight');
    waitForState($page, '@app-layout-scroller', 'element.scrollHeight <= element.clientHeight');
    waitForState($page, '@inbox-direct-message-messages', 'element.scrollHeight > element.clientHeight && element.scrollHeight - element.scrollTop - element.clientHeight < 2');
    $page->assertNoJavaScriptErrors();
});

test('the newest message stays in view when the composer grows under it', function (): void {
    collect(range(2, 24))->each(fn (int $minute) => UpsertInboxMessage::execute($this->account, incomingDirectMessage("m{$minute}", at: now()->subMinutes(60 - $minute))));
    $atBottom = 'element.scrollHeight > element.clientHeight && element.scrollHeight - element.scrollTop - element.clientHeight < 2';

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);
    waitForState($page, '@inbox-direct-message-input', inViewport());
    waitForState($page, '@inbox-direct-message-messages', $atBottom);
    waitForState($page, '@inbox-direct-message-messages', '(window.__scrollerHeight = element.clientHeight) > 0');

    $page->fill('@inbox-direct-message-input', "One\nTwo\nThree\nFour\nFive");
    waitForState($page, '@inbox-direct-message-messages', 'element.clientHeight < window.__scrollerHeight');
    waitForState($page, '@inbox-direct-message-messages', $atBottom);
    $page->assertNoJavaScriptErrors();
});

test('the conversation header names the person, the channel it came in on and labels its actions', function (): void {
    $this->conversation->forceFill(['subject_url' => 'https://ig.me/m/ana.fan'])->save();

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForText($page, '@inbox-direct-message-participant', 'Ana Fan');
    waitForText($page, '@inbox-direct-message-via', 'via @brand');
    waitForText($page, '@inbox-direct-message-resolve', 'Resolve');
    waitForText($page, '@inbox-direct-message-open', 'Open on Instagram');
    waitForLayout($page, '@inbox-direct-message-open', '@inbox-direct-message-header', 'a.right <= b.right && a.top >= b.top && a.bottom <= b.bottom');
    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'open'");
    waitForLayout($page, '@inbox-direct-message-window', '@inbox-direct-message-composer', 'a.bottom <= b.top + 1');
    $page->assertMissing('@inbox-direct-message-counter')->assertNoJavaScriptErrors();
});

test('a new conversation joins the top of the messages list on its own and the open one stays open', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m-second', at: now()->subHours(2), participant: 'igsid-2'));

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", "element.getAttribute('aria-current') === 'true'");

    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m-fresh', at: now(), participant: 'igsid-3'));
    $fresh = InboxConversation::query()->where('platform_conversation_id', 'igsid-3')->sole();
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitFor($page, "@inbox-direct-message-item:first-child @inbox-direct-message-card-{$fresh->id}");
    $page->assertCount('@inbox-direct-message-item', 3)
        ->assertAttribute("@inbox-direct-message-card-{$this->conversation->id}", 'aria-current', 'true')
        ->assertNoJavaScriptErrors();
});

test('a conversation resolved elsewhere leaves the messages list when the open one lands right after its row', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m-second', at: now()->subHours(2), participant: 'igsid-2'));
    $second = InboxConversation::query()->where('platform_conversation_id', 'igsid-2')->sole();

    $page = visit(route('app.inbox.index', ['tab' => 'messages', 'status' => 'unanswered']));

    waitForCount($page, '@inbox-direct-message-item', 2);
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", "element.getAttribute('aria-current') === 'true'");
    holdInboxReloadResponses($page, ['liveConversation', 'conversation']);
    resolveInboxConversationElsewhere($page, $this->conversation);
    releaseHeldResponses($page);

    waitForGone($page, "@inbox-direct-message-card-{$this->conversation->id}");
    $page->assertCount('@inbox-direct-message-item', 1)
        ->assertPresent("@inbox-direct-message-card-{$second->id}")
        ->assertNoJavaScriptErrors();
});

test('a message that arrives in the open conversation shows in the thread on its own', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", "element.getAttribute('aria-current') === 'true'");

    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m-arrived', at: now()->addMinute()));
    InboxMessage::query()->where('platform_message_id', 'm-arrived')->update(['body' => 'Are you there?']);
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitForText($page, '@inbox-direct-message-pane', 'Are you there?');
    waitForText($page, "@inbox-direct-message-card-{$this->conversation->id}", 'Are you there?');
    $page->assertNoJavaScriptErrors();
});

test('every message the person wrote shows their picture, never initials on some', function (): void {
    storeDirectMessage($this->account, 'm-2', 40, 'Second one');
    storeDirectMessage($this->account, 'm-3', 30, 'Third one');
    $this->conversation->refresh()->forceFill(['participant_avatar_path' => serveInboxImageFromTestDisk('inbox/ana.gif')])->save();
    InboxMessage::query()->where('platform_message_id', 'm-2')->update(['author_avatar_path' => 'inbox/missing.gif']);
    $avatars = '@inbox-direct-message-message[data-direction="inbound"] [data-slot="avatar-image"]';

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForCount($page, '@inbox-direct-message-message[data-direction="inbound"]', 3);
    waitForCountWhere($page, $avatars, 'element.complete && element.naturalWidth > 0', 3);
    expect(elementsMap($page, $avatars, "element.getAttribute('src')"))->toBe(array_fill(0, 3, Storage::url('inbox/ana.gif')));
    $page->assertNoJavaScriptErrors();
});

test('a message that is only a link reads as a shared link in the conversation list', function (): void {
    $preview = "[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";
    storeDirectMessage($this->account, 'm-link', 5, 'https://www.instagram.com/p/DeIGhGDSnmz/?stkn=abc');

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, $preview, __('inbox.direct_messages.shared_link'));
    $page->assertSeeIn($preview, __('inbox.direct_messages.shared_link'))->assertDontSeeIn($preview, 'https://');

    storeDirectMessage($this->account, 'm-own-link', 1, ' https://trypost.it/blog ', direction: MessageDirection::Outbound);
    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, $preview, __('inbox.direct_messages.you', ['text' => __('inbox.direct_messages.shared_link')]));
    $page->assertDontSeeIn($preview, 'https://')->assertNoJavaScriptErrors();
});

test('a photo still being copied shows as loading, never as an expired message', function (): void {
    $photo = storeDirectMessage($this->account, 'm-photo-pending', 5, null,
        media: [['type' => 'image']],
        attributes: [InboxMediaSlots::STORAGE => [InboxMediaSlots::PENDING_KEY => ['media:0:path' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=1']]]);
    $bubble = "[data-message-id=\"{$photo->id}\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, "{$bubble} @inbox-direct-message-media-pending", inViewport());
    $page->assertMissing("{$bubble} [data-testid=\"inbox-direct-message-unavailable\"]")->assertNoJavaScriptErrors();
});

test('a shared post that came without its link opens its picture in the lightbox', function (): void {
    $share = storeDirectMessage($this->account, 'm-share-no-link', 5, null, attributes: [
        'content' => ['type' => 'shared_post', 'title' => 'We are ❤️', 'thumbnail_path' => serveInboxImageFromTestDisk('inbox/shared-no-link.gif'), 'thumbnail_type' => 'image'],
    ]);
    $card = "[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-shared-post\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, "{$card} @inbox-direct-message-shared-post-image", 'element.complete && element.naturalWidth > 0');
    $page->assertMissing("{$card} [data-testid=\"inbox-direct-message-shared-post-link\"]")->click("{$card} [data-testid=\"inbox-direct-message-shared-post-thumbnail\"]");
    waitForState($page, '@media-lightbox-image', "element.getAttribute('src') === ".json_encode(Storage::url('inbox/shared-no-link.gif')));
    $page->assertSeeIn($card, 'We are ❤️')->assertNoJavaScriptErrors();
});

test('resolving this conversation from the menu resolves only the open one', function (): void {
    $second = createSecondDirectConversation($this->account);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1-again', at: now()->subMinutes(30)));

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForText($page, '@inbox-direct-message-participant', 'Ana Fan');
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-conversation', inViewport());
    $page->assertSeeIn('@inbox-resolve-conversation', __('inbox.resolve_menu.messages_conversation'));
    $page->click('@inbox-resolve-conversation');

    waitForDatabase($page, fn (): bool => $this->conversation->fresh()->open_count === 0);
    waitForState($page, '@inbox-messages-count', "element.textContent.trim() === '1'");
    $page->assertNoJavaScriptErrors();

    expect($second->fresh()->open_count)->toBe(1);
});

test('a message the person deleted reads as deleted, never with what it said', function (): void {
    InboxMessage::query()->where('platform_message_id', 'm1')->update(['body' => 'Secret text', 'removed_at' => now()]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForText($page, '@inbox-direct-message-removed', __('inbox.direct_messages.removed'));
    $page->assertDontSeeIn('@inbox-direct-message-messages', 'Secret text')->assertNoJavaScriptErrors();
});

test('an attachment opens its link with its title, and one with an unsafe link is only named', function (): void {
    storeDirectMessage($this->account, 'm-file', 10, null, attributes: ['content' => ['type' => 'attachment', 'url' => 'https://cdn.example.test/menu.pdf', 'title' => 'menu.pdf']]);
    $unsafe = storeDirectMessage($this->account, 'm-unsafe', 5, null, attributes: ['content' => ['type' => 'attachment', 'url' => 'javascript:alert(1)']]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForCount($page, '@inbox-direct-message-attachment', 2);
    $page->assertAttribute('a[data-testid="inbox-direct-message-attachment"]', 'href', 'https://cdn.example.test/menu.pdf')
        ->assertAttribute('a[data-testid="inbox-direct-message-attachment"]', 'target', '_blank')
        ->assertSeeIn('a[data-testid="inbox-direct-message-attachment"]', 'menu.pdf');

    $unsafeAttachment = "[data-message-id=\"{$unsafe->id}\"] [data-testid=\"inbox-direct-message-attachment\"]";
    waitForState($page, $unsafeAttachment, "element.tagName === 'SPAN' && !element.hasAttribute('href')");
    $page->assertSeeIn($unsafeAttachment, __('inbox.direct_messages.content.open_attachment'))->assertNoJavaScriptErrors();
});

test('a conversation card counts its open messages and turns into a check once resolved', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1-again', at: now()->subMinutes(30)));

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    $card = "@inbox-direct-message-card-{$this->conversation->id}";
    waitForText($page, "{$card} @inbox-direct-message-card-count", '2');
    $page->assertMissing("[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-answered\"]");

    waitForState($page, '@inbox-direct-message-resolve', inViewport());
    $page->click('@inbox-direct-message-resolve');
    waitFor($page, "{$card} @inbox-direct-message-card-answered");
    $page->assertMissing("[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-count\"]")->assertNoJavaScriptErrors();
});

test('a sent message becomes the preview of its conversation card', function (): void {
    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Thanks for writing!');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    $page->click('@inbox-direct-message-send');

    waitForText($page, "@inbox-direct-message-card-{$this->conversation->id} @inbox-direct-message-card-preview", __('inbox.direct_messages.you', ['text' => 'Thanks for writing!']));
    $page->assertNoJavaScriptErrors();
});

test('a Mastodon private mention starts with the handle, sends nothing without more, and has no reply window', function (): void {
    $mastodon = SocialAccount::factory()->mastodon()->withDirectMessageScopes()->create(['workspace_id' => $this->account->workspace_id]);
    $private = InboxConversation::factory()->create([
        'social_account_id' => $mastodon->id,
        'kind' => ConversationKind::DirectMessage,
        'participant_name' => 'Fan',
        'participant_username' => 'fan@m.social',
        'last_inbound_at' => now()->subMinutes(5),
        'last_message_at' => now()->subMinutes(5),
    ]);
    InboxMessage::factory()->for($private, 'conversation')->create(['author_username' => 'fan@m.social', 'body' => 'Psst', 'platform_created_at' => now()->subMinutes(5)]);
    RecountInboxConversation::execute($private);

    $page = visit(route('app.inbox.conversations.show', $private));

    waitForState($page, '@inbox-direct-message-input', "element.value === '@fan@m.social '");
    waitForState($page, '@inbox-direct-message-send', 'element.disabled');
    $page->assertMissing('@inbox-direct-message-window');

    $page->fill('@inbox-direct-message-input', '@fan@m.social thanks!');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    $page->click('@inbox-direct-message-send');

    waitForState($page, '@inbox-direct-message-message[data-direction="outbound"]', "element.dataset.status === 'sending'");
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->value('body'))->toBe('@fan@m.social thanks!');
    $page->assertNoJavaScriptErrors();
});

test('a message refused because the window closed says why and keeps the draft', function (): void {
    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $this->conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();
    $page->fill('@inbox-direct-message-input', 'Are you there?');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    $page->click('@inbox-direct-message-send');

    $reason = __('inbox.errors.window_closed', ['network' => 'Instagram', 'person' => '@ana.fan', 'window' => trans_choice('inbox.errors.window_hours', 24)]);
    waitForText($page, '@inbox-direct-message-error', $reason);
    waitForState($page, '@inbox-direct-message-input', "element.value === 'Are you there?' && element.getAttribute('aria-invalid') === 'true'");
    waitForGone($page, '@inbox-direct-message-message[data-direction="outbound"]');
    $page->assertNoJavaScriptErrors();
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->exists())->toBeFalse();
});

test('a member who needs approval reads messages without resolve, composer or bulk controls', function (): void {
    $member = workspaceMember($this->account->workspace, 'approval');
    connectAiTo($member);
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-thread', inViewport());
    waitFor($page, '@inbox-direct-message-message');
    $page->assertMissing('@inbox-direct-message-resolve')
        ->assertMissing('@inbox-direct-message-composer-bar')
        ->assertMissing('@inbox-bulk-resolve')
        ->assertNoJavaScriptErrors();
});

test('a conversation on a channel that lost message access offers to reconnect instead of the composer', function (): void {
    $this->account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-composer-bar', inViewport());
    waitForState($page, '@inbox-direct-message-composer-bar @inbox-reply-reconnect', inViewport());
    waitFor($page, '@inbox-direct-message-message');
    $page->assertMissing('@inbox-direct-message-window')->assertMissing('@inbox-direct-message-input')->assertNoJavaScriptErrors();
});

test('opening Messages drops a picked channel without messages and says why each one cannot be picked', function (): void {
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->account->workspace_id]);
    $withoutMessages = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['workspace_id' => $this->account->workspace_id]);

    $page = visit(route('app.inbox.index', ['channels' => [$this->account->id, $youtube->id]]));

    waitForState($page, '@inbox-tab-messages', inViewport());
    $page->click('@inbox-tab-messages');
    waitForCondition($page, "location.search.includes('tab=messages')");
    $page->assertScript("location.search.includes('{$this->account->id}')", true)
        ->assertScript("location.search.includes('{$youtube->id}')", false);

    $page->click('@inbox-channel-filter');
    waitForState($page, "@inbox-channel-option-{$youtube->id}", inViewport()." && element.getAttribute('aria-disabled') === 'true'");
    $page->hover("@inbox-channel-option-{$youtube->id}");
    waitForText($page, "@inbox-channel-reason-{$youtube->id}", __('inbox.direct_messages.unsupported_channel', ['network' => 'YouTube']));

    $page->click('@inbox-channel-filter');
    waitForGone($page, '[data-slot="popover-content"]');
    $page->click('@inbox-channel-filter');
    waitForState($page, "@inbox-channel-option-{$withoutMessages->id}", inViewport()." && element.getAttribute('aria-disabled') === 'true'");
    $page->hover("@inbox-channel-option-{$withoutMessages->id}");
    waitForText($page, "@inbox-channel-reason-{$withoutMessages->id}", __('inbox.direct_messages.reconnect_channel'));
    $page->assertNoJavaScriptErrors();
});

test('a channel picked in the address that cannot show messages can still be unpicked', function (): void {
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->account->workspace_id]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages', 'channels' => [$this->account->id, $youtube->id]]));

    waitForState($page, '@inbox-channel-filter', inViewport());
    $page->click('@inbox-channel-filter');
    waitForState($page, "@inbox-channel-option-{$youtube->id}", inViewport()." && 'disabled' in element.dataset");
    $page->click("@inbox-channel-checkbox-{$youtube->id}");
    waitForCondition($page, "!location.search.includes('{$youtube->id}')");
    $page->assertScript("location.search.includes('{$this->account->id}')", true)->assertNoJavaScriptErrors();
});

test('a message that arrives in the open conversation shows at once and keeps the draft', function (): void {
    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Half a thought');
    storeDirectMessage($this->account, 'm-live', 0, 'Still there?');
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitForText($page, '@inbox-direct-message-messages', 'Still there?');
    waitForState($page, '@inbox-direct-message-input', "element.value === 'Half a thought'");
    $page->assertNoJavaScriptErrors();
});

test('each conversation keeps its own draft when the user switches between them', function (): void {
    $second = createSecondDirectConversation($this->account);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Draft for Ana');
    $page->click("@inbox-direct-message-card-{$second->id}");
    waitForText($page, '@inbox-direct-message-participant', 'Bia Lima');
    waitForState($page, '@inbox-direct-message-input', "element.value === ''");

    $page->click("@inbox-direct-message-card-{$this->conversation->id}");
    waitForText($page, '@inbox-direct-message-participant', 'Ana Fan');
    waitForState($page, '@inbox-direct-message-input', "element.value === 'Draft for Ana'");
    $page->assertNoJavaScriptErrors();
});

test('filters that match no conversation say so on Messages', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages', 'status' => 'resolved']));

    waitForText($page, '@inbox-empty-filtered', __('inbox.direct_messages.filtered_title'));
    $page->assertMissing('@inbox-direct-message-thread')->assertNoJavaScriptErrors();
});

test('a long link stays inside its bubble on a phone and opens in a new tab', function (): void {
    $url = 'https://www.facebook.com/permalink.php?story_fbid=pfbid0'.str_repeat('Abc123', 30).'&id=61550000000000';
    InboxMessage::query()->where('platform_message_id', 'm1')->update(['body' => "Ana replied to a post. View post({$url})"]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation))->resize(390, 844);

    waitFor($page, '@inbox-message-link');
    waitForLayout($page, '@inbox-direct-message-bubble', '@inbox-direct-message-messages', 'a.left >= b.left && a.right <= b.right');
    $page->assertAttribute('@inbox-message-link', 'href', $url)
        ->assertAttribute('@inbox-message-link', 'target', '_blank')
        ->assertAttribute('@inbox-message-link', 'rel', 'noopener noreferrer')
        ->assertNoJavaScriptErrors();
});

test('messages group into runs with one picture and one time line each', function (): void {
    $start = InboxMessage::query()->where('platform_message_id', 'm1')->value('platform_created_at');
    $teammate = User::factory()->create();
    $message = fn (int $minutes): InboxMessage => InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id,
        'platform_created_at' => $start->addMinutes($minutes),
    ]);
    $reply = fn (int $minutes, User $user, DeliveryStatus $status = DeliveryStatus::Sent): InboxMessage => InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id,
        'platform_created_at' => $start->addMinutes($minutes),
        'sent_by_user_id' => $user->id,
        'delivery_status' => $status,
    ]);

    $message(1);
    $endsFirstRun = $message(2);
    $afterGap = $message(8);
    $reply(9, $this->user);
    $endsOwnReplies = $reply(10, $this->user);
    $reply(11, $teammate);
    $failed = $reply(12, $teammate, DeliveryStatus::Failed);
    $sending = $reply(13, $teammate, DeliveryStatus::Sending);
    $endsTeammateReplies = $reply(14, $teammate);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1440, 900);

    waitForCount($page, '@inbox-direct-message-message', 10);
    expect(elementsMap($page, '@inbox-direct-message-message:has(@inbox-direct-message-avatar)', 'element.dataset.messageId'))
        ->toEqualCanonicalizing([$endsFirstRun->id, $afterGap->id])
        ->and(elementsMap($page, '@inbox-direct-message-message:has(@inbox-direct-message-meta)', 'element.dataset.messageId'))
        ->toEqualCanonicalizing([$endsFirstRun->id, $afterGap->id, $endsOwnReplies->id, $failed->id, $sending->id, $endsTeammateReplies->id]);
    $page->assertNoJavaScriptErrors();
});

test('the conversation list scrolls right up to its divider', function (): void {
    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1440, 900);

    waitFor($page, '@inbox-direct-message-items-scroller');
    waitForLayout($page, '@inbox-direct-message-items-scroller', '@inbox-direct-message-list', 'Math.abs(a.right - b.right) <= 1');
    $page->assertNoJavaScriptErrors();
});

test('a shared post whose preview no longer loads falls back to its card with the title and the link', function (): void {
    serveInboxImageFromTestDisk('inbox/served.gif');
    $share = storeDirectMessage($this->account, 'm-share-expired', 5, null, attributes: [
        'content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc/', 'title' => 'Old drop', 'thumbnail_path' => 'inbox/expired.gif', 'thumbnail_type' => 'image'],
    ]);
    $card = "[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-shared-post\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $card, inViewport());
    waitForGone($page, "{$card} [data-testid=\"inbox-direct-message-shared-post-thumbnail\"]");
    $page->assertSeeIn($card, 'Old drop')
        ->assertAttribute("{$card} [data-testid=\"inbox-direct-message-shared-post-link\"]", 'href', 'https://www.instagram.com/p/abc/')
        ->assertMissing("[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-unavailable\"]")
        ->assertNoJavaScriptErrors();
});

test('on mobile the browser back button returns from the thread to the list', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', at: now()->subMinute(), participant: 'igsid-2'));
    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(390, 844);

    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    $page->click("@inbox-direct-message-card-{$this->conversation->id}");
    waitForState($page, '@inbox-back', inViewport());
    waitForPath($page, route('app.inbox.conversations.show', $this->conversation, absolute: false));

    $page->script('history.back()');
    waitForPath($page, route('app.inbox.index', absolute: false));
    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    waitForState($page, '@inbox-direct-message-pane', 'element.getBoundingClientRect().height === 0');
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-all', inViewport());
    $page->assertMissing('@inbox-resolve-conversation')->assertNoJavaScriptErrors();
});

test('a conversation read for the filters before they changed never joins the Messages list of the new filters', function (): void {
    $resolved = createSecondDirectConversation($this->account);
    InboxMessage::query()->where('inbox_conversation_id', $resolved->id)->update(['resolved_at' => now()]);
    RecountInboxConversation::execute($resolved);

    $page = visit(route('app.inbox.index', ['tab' => 'messages', 'sort' => 'newest']));

    waitFor($page, "@inbox-direct-message-card-{$this->conversation->id}");
    holdInboxPartialReloads($page, 'liveConversation');
    storeDirectMessage($this->account, 'm-fresh', 0, 'Fresh hello', participant: 'igsid-3');
    $fresh = InboxConversation::query()->where('platform_conversation_id', 'igsid-3')->sole();
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);
    waitForCondition($page, 'window.__heldRequests.length > 0');

    $page->click('@inbox-status-filter');
    waitForState($page, '@inbox-status-resolved', inViewport());
    $page->click('@inbox-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    waitFor($page, "@inbox-direct-message-card-{$resolved->id}");
    waitForGone($page, "@inbox-direct-message-card-{$this->conversation->id}");

    releaseHeldRequests($page);
    waitForCondition($page, 'window.__heldRequestsDone === 1');
    letPageRun($page, 300);
    $page->assertMissing("@inbox-direct-message-card-{$fresh->id}")
        ->assertPresent("@inbox-direct-message-card-{$resolved->id}")
        ->assertNoJavaScriptErrors();
});

function fillDirectThread(SocialAccount $account): void
{
    collect(range(2, 24))->each(fn (int $minute) => UpsertInboxMessage::execute($account, incomingDirectMessage("m{$minute}", at: now()->subMinutes(60 - $minute))));
}

function directThreadAtBottom(): string
{
    return 'element.scrollHeight > element.clientHeight && element.scrollHeight - element.scrollTop - element.clientHeight < 2';
}

function scrollDirectThreadToTop(mixed $page): void
{
    onElement($page, '@inbox-direct-message-messages', "element.dispatchEvent(new WheelEvent('wheel', { deltaY: -100 })); element.scrollTo({ top: 0 }); element.dispatchEvent(new Event('scroll'))");
    waitForState($page, '@inbox-direct-message-messages', 'element.scrollTop < 5');
}

test('a message that arrives while the reader is at the newest one keeps the thread on it', function (): void {
    fillDirectThread($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    storeDirectMessage($this->account, 'm-live', 0, 'Still there?');
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitForText($page, '@inbox-direct-message-messages', 'Still there?');
    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    $page->assertNoJavaScriptErrors();
});

test('a thread on its newest message stays there when the pane gets shorter before the browser reports the scroll', function (): void {
    fillDirectThread($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    onElement($page, '@inbox-direct-message-messages', "element.style.maxHeight = (element.clientHeight - 300) + 'px'; element.dispatchEvent(new Event('scroll'))");

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    $page->assertNoJavaScriptErrors();
});

test('a message that arrives while the reader scrolled up to older ones leaves them where they were', function (): void {
    fillDirectThread($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    scrollDirectThreadToTop($page);
    storeDirectMessage($this->account, 'm-live', 0, 'Still there?');
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitForText($page, '@inbox-direct-message-messages', 'Still there?');
    letPageRun($page, 500);
    waitForState($page, '@inbox-direct-message-messages', 'element.scrollTop < 5');
    $page->assertNoJavaScriptErrors();
});

test('sending a message after scrolling up brings the thread back to the newest one', function (): void {
    fillDirectThread($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    scrollDirectThreadToTop($page);
    $page->fill('@inbox-direct-message-input', 'On my way');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    $page->click('@inbox-direct-message-send');

    waitForText($page, '@inbox-direct-message-messages', 'On my way');
    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    $page->assertNoJavaScriptErrors();
});

test('on mobile changing the sort with a thread open shows the list again, and news alone keeps the thread open', function (): void {
    createSecondDirectConversation($this->account);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(390, 844);

    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    $page->click("@inbox-direct-message-card-{$this->conversation->id}");
    waitForState($page, '@inbox-back', inViewport());

    storeDirectMessage($this->account, 'm-live', 0, 'Still there?');
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);
    waitForText($page, '@inbox-direct-message-messages', 'Still there?');
    letPageRun($page, 300);
    waitForState($page, '@inbox-back', inViewport());

    $page->click('@inbox-filters-menu');
    waitForState($page, '@inbox-sort-oldest', inViewport());
    $page->click('@inbox-sort-oldest');
    waitForCondition($page, "location.search.includes('sort=oldest')");

    waitForState($page, "@inbox-direct-message-card-{$this->conversation->id}", inViewport());
    waitForState($page, '@inbox-direct-message-pane', 'element.getBoundingClientRect().height === 0');
    $page->assertNoJavaScriptErrors();
});

test('a story mention says so and links to the story, and an unsafe story link is left out', function (): void {
    $unsafe = storeDirectMessage($this->account, 'm-story-unsafe', 10, null, attributes: ['content' => ['type' => 'story_reply', 'url' => 'javascript:alert(1)']]);
    $mention = storeDirectMessage($this->account, 'm-story-mention', 5, null, attributes: ['content' => ['type' => 'story_mention', 'url' => 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=2']]);
    $line = "[data-message-id=\"{$mention->id}\"] [data-testid=\"inbox-direct-message-story-mention\"]";
    $preview = "[data-testid=\"inbox-direct-message-card-{$this->conversation->id}\"] [data-testid=\"inbox-direct-message-card-preview\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $line, inViewport());
    waitForText($page, $preview, __('inbox.direct_messages.content.story_mention'));
    $page->assertSeeIn($line, __('inbox.direct_messages.content.story_mention'))
        ->assertAttribute("{$line} a", 'href', 'https://lookaside.fbsbx.com/ig_messaging_cdn/?asset_id=2')
        ->assertAttribute("{$line} a", 'target', '_blank')
        ->assertAttribute("{$line} a", 'rel', 'noopener noreferrer')
        ->assertPresent("[data-message-id=\"{$unsafe->id}\"] [data-testid=\"inbox-direct-message-story-reply\"]")
        ->assertMissing("[data-message-id=\"{$unsafe->id}\"] [data-testid=\"inbox-direct-message-story-reply\"] a")
        ->assertNoJavaScriptErrors();
});

test('a message with several photos and a video shows each, opens the one clicked, and counts repeated reactions', function (): void {
    $message = storeDirectMessage($this->account, 'm-album', 5, null, media: [
        ['type' => 'image', 'path' => serveInboxImageFromTestDisk('inbox/a.gif')],
        ['type' => 'image', 'path' => serveInboxImageFromTestDisk('inbox/b.gif')],
        ['type' => 'video', 'path' => 'inbox/clip.mp4'],
    ], attributes: ['reactions' => [['emoji' => '❤', 'user_id' => 'igsid-1'], ['emoji' => '❤', 'user_id' => 'ig-me'], ['emoji' => '😂', 'user_id' => 'igsid-1']]]);
    $bubble = "[data-message-id=\"{$message->id}\"]";
    $media = "{$bubble} [data-testid=\"inbox-direct-message-media\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForCount($page, $media, 3);
    $page->assertCount("{$bubble} [data-testid=\"inbox-direct-message-media-image\"]", 2)
        ->assertPresent("{$media}:nth-child(3) video");
    expect(elementsMap($page, "{$bubble} [data-testid=\"inbox-direct-message-reactions\"] > span", 'element.textContent.replace(/\s+/g, "")'))->toBe(['❤2', '😂']);

    $page->click("{$media}:nth-child(2)");
    waitForState($page, '@media-lightbox-image', "element.src.endsWith('inbox/b.gif')");
    $page->assertNoJavaScriptErrors();
});

test('a shared post whose picture failed shows it once the message comes back with a working one', function (): void {
    serveInboxImageFromTestDisk('inbox/share.gif');
    $share = storeDirectMessage($this->account, 'm-share-expired', 5, null, attributes: [
        'content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc/', 'title' => 'New drop is live', 'thumbnail_path' => 'inbox/expired.gif', 'thumbnail_type' => 'image'],
    ]);
    $card = "[data-message-id=\"{$share->id}\"] [data-testid=\"inbox-direct-message-shared-post\"]";
    $thumbnail = "{$card} [data-testid=\"inbox-direct-message-shared-post-image\"]";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, $card, inViewport());
    waitForGone($page, $thumbnail);

    $share->forceFill(['content' => [...$share->content, 'thumbnail_path' => 'inbox/share.gif']])->save();
    broadcastToPage($page, "workspace.{$this->account->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'direct_message', 'channel_id' => $this->account->id]);

    waitForState($page, $thumbnail, 'element.complete && element.naturalWidth > 0');
    $page->assertNoJavaScriptErrors();
});

test('loading older messages keeps the reader on the message they were reading', function (): void {
    config()->set('app.pagination.default', 15);
    collect(range(1, 39))->each(fn (int $step) => UpsertInboxMessage::execute($this->account, incomingDirectMessage("o{$step}", at: now()->subMinutes(60 + 6 * $step))));
    $reading = InboxMessage::query()->where('platform_message_id', 'o14')->value('id');
    $olderPageOldest = InboxMessage::query()->where('platform_message_id', 'o29')->value('id');
    $offset = "(document.querySelector('[data-message-id=\"{$reading}\"]').getBoundingClientRect().top - element.getBoundingClientRect().top)";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize(1280, 800);

    waitForState($page, '@inbox-direct-message-messages', directThreadAtBottom());
    $readAt = $page->script("((element) => { element.dispatchEvent(new WheelEvent('wheel', { deltaY: -100 })); element.scrollTo({ top: 0 }); element.dispatchEvent(new Event('scroll')); return {$offset}; })(document.querySelector('[data-testid=\"inbox-direct-message-messages\"]'))");

    waitFor($page, "@inbox-direct-message-message[data-message-id=\"{$olderPageOldest}\"]");
    letPageRun($page, 500);

    waitForLayout($page, "@inbox-direct-message-message[data-message-id=\"{$reading}\"]", '@inbox-direct-message-messages', "Math.abs(a.top - b.top - {$readAt}) < 20");
    $page->assertNoJavaScriptErrors();
});
