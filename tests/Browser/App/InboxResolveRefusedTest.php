<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Love it']);
    RecountInboxConversation::execute($this->conversation);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

test('a resolve the server refuses says so and leaves the comment open without the error page', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-resolve', inViewport());
    $this->comment->delete();
    $page->click('@inbox-resolve');

    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'false' && !element.disabled");
    waitForText($page, '[data-sonner-toast]', __('inbox.errors.resolve_failed'));
    waitForGone($page, '#inertia-error-dialog');
    $page->assertNoJavaScriptErrors();
});

test('a bulk resolve the server refuses says so and leaves the conversation open without the error page', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-conversation', inViewport());
    $this->conversation->delete();
    $page->click('@inbox-resolve-conversation');

    waitForText($page, '[data-sonner-toast]', __('inbox.errors.resolve_failed'));
    waitForGone($page, '#inertia-error-dialog');
    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'false'");
    $page->assertNoJavaScriptErrors();
});
