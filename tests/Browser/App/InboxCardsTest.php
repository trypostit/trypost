<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'body' => 'Love it',
        'author_username' => 'fan.bsky.social',
        'platform_url' => route('app.inbox.index'),
    ]);
    RecountInboxConversation::execute($this->conversation);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

test('the resolve button in the card footer resolves the comment and undoes it', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-resolve', inViewport());
    $page->assertSeeIn('@inbox-resolve', __('inbox.message.resolve'))->click('@inbox-resolve');
    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'true' && !element.disabled");
    waitForState($page, '@inbox-resolve', inViewport());
    $page->assertSeeIn('@inbox-resolve', __('inbox.message.resolved'));
    expect($this->comment->fresh()->resolved_at)->not->toBeNull();

    $page->click('@inbox-resolve');
    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'false' && !element.disabled");
    $page->assertSeeIn('@inbox-resolve', __('inbox.message.resolve'))->assertNoJavaScriptErrors();
    expect($this->comment->fresh()->resolved_at)->toBeNull();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('the card footer keeps its controls inside the card on a phone', function (): void {
    $page = visit(route('app.inbox.index'))->resize(390, 900);

    waitForState($page, '@inbox-comment-footer', inViewport());
    waitForLayout($page, '@inbox-comment-card', '@inbox-comment-footer', 'b.left >= a.left && b.right <= a.right && b.bottom <= a.bottom');
    waitForLayout($page, '@inbox-comment-card', '@inbox-comment-menu', 'b.right <= a.right');
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->assertNoJavaScriptErrors();
});

test('the reply pill sends on Enter, grows with the text and shows the counter only near the limit', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    waitForState($page, '@inbox-reply-composer', inViewport());
    $page->assertMissing('@inbox-reply-counter');

    [$height] = elementsMap($page, '@inbox-reply-input', 'element.getBoundingClientRect().height');
    $page->fill('@inbox-reply-input', str_repeat('A long reply line. ', 12));
    waitForState($page, '@inbox-reply-input', "element.getBoundingClientRect().height > {$height}");
    $page->assertMissing('@inbox-reply-counter');

    $page->fill('@inbox-reply-input', str_repeat('a', 290));
    waitForState($page, '@inbox-reply-counter', inViewport());
    $page->assertSeeIn('@inbox-reply-counter', '290/300');

    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!');
    waitForGone($page, '@inbox-reply-counter');
    $page->keys('@inbox-reply-input', 'Enter');

    waitForState($page, '@inbox-outbound-message', "element.dataset.status === 'sending'");
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->value('body'))->toBe('@fan.bsky.social thanks!');
    Queue::assertPushed(SendOutboundInboxMessage::class);
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('the emoji button inside the reply pill opens the picker', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-reply-emoji', inViewport());
    $page->click('@inbox-reply-emoji');
    waitForState($page, '[role="dialog"]', inViewport());
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('try again in the card menu sends the failed reply again', function (): void {
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => 'delivery_failed',
    ]);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-comment-menu', inViewport());
    $page->click('@inbox-comment-menu');
    waitForState($page, '@inbox-comment-retry', inViewport());
    $page->click('@inbox-comment-retry');
    waitForState($page, '@inbox-outbound-message', "element.dataset.status === 'sending'");
    $page->assertNoJavaScriptErrors();

    expect($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Sending);
});

test('a post the inbox cannot link shows where it was published and opens on the network', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-subject-footer', inViewport());
    $page->assertAttribute('@inbox-subject-card', 'data-linked', 'false')
        ->assertSeeIn('@inbox-subject-published-via', __('posts.publish.published_via'))
        ->assertMissing('@inbox-subject-created-by')
        ->assertMissing('@inbox-subject-details')
        ->assertAttribute('@inbox-subject-link', 'href', $this->conversation->subject_url)
        ->assertAttribute('@inbox-subject-link', 'target', '_blank');
    waitForState($page, '@inbox-subject-link', inViewport());
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('a post published through TryPost names its author, shows its media and opens its details', function (int $width): void {
    $author = User::factory()->create(['name' => 'Paula Writer']);
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create([
        'user_id' => $author->id,
        'content' => 'My launch post',
        'platform_post_id' => 'launch-1',
        'media' => [['id' => 'm1', 'url' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'type' => 'image', 'mime_type' => 'image/png']],
    ]);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-subject-created-by', inViewport());
    $page->assertAttribute('@inbox-subject-card', 'data-linked', 'true')
        ->assertSeeIn('@inbox-subject-created-by', 'Paula Writer')
        ->assertVisible('@inbox-subject-post-media')
        ->assertMissing('@inbox-subject-link');

    waitForState($page, '@inbox-subject-details', inViewport());
    $page->click('@inbox-subject-details');
    waitForState($page, "@post-details-actions-{$post->id}", inViewport());
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('the post media opens in the media viewer without opening the details', function (): void {
    $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create([
        'content' => 'My launch post',
        'media' => [['id' => 'm1', 'url' => $pixel, 'type' => 'image', 'mime_type' => 'image/png']],
    ]);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-subject-post-media', inViewport());
    $page->click('@inbox-subject-post-media');
    waitForState($page, '@media-lightbox', inViewport());
    $page->assertAttribute('@media-lightbox-image', 'src', $pixel)
        ->assertMissing("@post-details-actions-{$post->id}");

    $page->click('@media-lightbox-close');
    waitForGone($page, '@media-lightbox');
    $page->assertMissing('@media-lightbox')->assertNoJavaScriptErrors();
});

test('clicking a linked post card opens its details too', function (): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->imported()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-subject-published-via', inViewport());
    $page->assertMissing('@inbox-subject-created-by');
    $page->hover('@inbox-subject-published-via');
    waitForText($page, '@inbox-tooltip', __('posts.publish.published_directly_from', ['network' => 'Bluesky']));
    waitForState($page, '@inbox-tooltip', inViewport());

    $page->click('@inbox-subject-open-details');
    waitForState($page, "@post-details-actions-{$post->id}", inViewport());
    $page->assertNoJavaScriptErrors();
});

test('a linked post in the list view opens its details', function (int $width): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.list.index'))->resize($width, 900);

    waitForState($page, '@inbox-subject-card', inViewport());
    $page->assertAttribute('@inbox-subject-card', 'data-linked', 'true')->click('@inbox-subject-card');
    waitForState($page, "@post-details-actions-{$post->id}", inViewport());
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('our replies say discreetly whether they were sent from TryPost or from the network', function (): void {
    $fromTryPost = InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'direction' => MessageDirection::Outbound,
        'origin' => 'trypost',
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Sent,
        'body' => 'Thanks from TryPost',
    ]);
    $fromNetwork = InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'direction' => MessageDirection::Outbound,
        'origin' => 'network',
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Sent,
        'body' => 'Thanks from the app',
    ]);

    $page = visit(route('app.inbox.index'));

    waitForText($page, "[data-message-id=\"{$fromTryPost->id}\"] @inbox-message-origin", 'via TryPost');
    waitForText($page, "[data-message-id=\"{$fromNetwork->id}\"] @inbox-message-origin", 'via Bluesky');
    $page->assertMissing("[data-message-id=\"{$this->comment->id}\"] [data-testid=\"inbox-message-origin\"]")
        ->assertDontSeeIn('@inbox-comment-footer', 'Comment on')
        ->assertNoJavaScriptErrors();
});

test('every comment card names the channel that received it', function (): void {
    $channel = $this->conversation->socialAccount;
    $channel->update(['username' => 'brand.bsky.social']);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-comment-channel', 'brand.bsky.social');
    $page->assertSeeIn('@inbox-comment-channel', 'brand.bsky.social')->assertNoJavaScriptErrors();
});

test('a comment the channel hid on the network shows the hidden icon with what it means', function (): void {
    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-message-author');
    $page->assertMissing('@inbox-message-hidden');

    $this->comment->forceFill(['hidden_at' => now()])->save();
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-message-hidden', inViewport());
    $page->hover('@inbox-message-hidden');
    waitForText($page, '[role="tooltip"]', __('inbox.message.hidden', ['network' => $this->conversation->socialAccount->platform->label()]));
    $page->assertNoJavaScriptErrors();
});

test('an instagram channel lists its posts as full cards, and a video without a still shows its first frame', function (): void {
    $instagram = SocialAccount::factory()->instagramFacebook()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);
    $post = Post::factory()->forAccount($instagram)->published()->create([
        'content' => 'Reel caption',
        'media' => [['id' => 'v1', 'url' => 'https://cdn.example.test/reel.mp4', 'type' => 'video', 'mime_type' => 'video/mp4']],
    ]);
    $reel = InboxConversation::factory()->create(['workspace_id' => $instagram->workspace_id, 'social_account_id' => $instagram->id, 'post_id' => $post->id]);
    InboxMessage::factory()->for($reel, 'conversation')->create(['body' => 'Nice reel']);
    RecountInboxConversation::execute($reel);
    $card = "[data-testid=\"inbox-post-card-{$reel->id}\"]";

    $page = visit(route('app.channels.inbox', $instagram));

    waitForText($page, $card, 'Reel caption');
    $page->assertVisible("{$card} [data-testid=\"inbox-post-card-video-frame\"]")
        ->assertAttribute("{$card} [data-testid=\"inbox-post-card-video-frame\"]", 'src', 'https://cdn.example.test/reel.mp4#t=0.1')
        ->assertNoJavaScriptErrors();
});

test('clicking our own reply aims the reply box at the comment it answered', function (): void {
    $answered = InboxMessage::factory()->answered()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'author_username' => 'friend.bsky.social',
        'body' => 'Me too',
        'platform_created_at' => now()->subMinutes(30),
    ]);
    InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $answered->id,
        'root_id' => $this->comment->id,
        'body' => 'Thanks friend',
        'platform_created_at' => now()->subMinutes(20),
    ]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-replying-to', '@fan.bsky.social');
    waitForState($page, '@inbox-outbound-message', inViewport());
    $page->click('@inbox-outbound-message');

    waitForText($page, '@inbox-replying-to', '@friend.bsky.social');
    waitForState($page, '@inbox-reply-input', "element.value === '@friend.bsky.social '");
    $page->assertDontSeeIn('@inbox-replying-to', '@fan.bsky.social')->assertNoJavaScriptErrors();
});

test('picking an emoji puts it at the caret, closes the picker and keeps typing there', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $page->fill('@inbox-reply-input', '@fan.bsky.social Thanks !');
    onElement($page, '@inbox-reply-input', "element.focus(); element.setSelectionRange(element.value.indexOf('!'), element.value.indexOf('!'))");

    $page->click('@inbox-reply-emoji');
    waitForState($page, '@emoji-picker-option', inViewport());
    [$emoji] = elementsMap($page, '@emoji-picker-option', 'element.textContent.trim()');
    $page->click('@emoji-picker-option');

    waitForGone($page, '@emoji-picker-scroll');
    $expected = json_encode("@fan.bsky.social Thanks {$emoji}!");
    waitForState($page, '@inbox-reply-input', "element.value === {$expected} && document.activeElement === element && element.selectionStart === element.value.indexOf('!')");
    $page->assertNoJavaScriptErrors();
});

test('enter sends nothing while the reply is only the mention or too long, and shift enter adds a line', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    waitForState($page, '@inbox-reply-send', 'element.disabled');
    $page->keys('@inbox-reply-input', 'Enter');

    $page->fill('@inbox-reply-input', str_repeat('a', 301));
    waitForText($page, '@inbox-reply-counter', '301/300');
    waitForState($page, '@inbox-reply-input', "element.getAttribute('aria-invalid') === 'true'");
    waitForState($page, '@inbox-reply-send', 'element.disabled');
    $page->keys('@inbox-reply-input', 'Enter');

    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks');
    waitForState($page, '@inbox-reply-send', '!element.disabled');
    $page->keys('@inbox-reply-input', 'Shift+Enter');
    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social thanks\\n'");

    letPageRun($page, 500);
    $page->assertMissing('@inbox-outbound-message')->assertNoJavaScriptErrors();
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->exists())->toBeFalse();
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
});

test('the arrow keys at the ends of the reply move it between the open comments', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['author_username' => 'second.bsky.social', 'platform_created_at' => now()->subMinutes(10)]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['author_username' => 'third.bsky.social', 'platform_created_at' => now()->subMinutes(20)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-input', "element.value === '@second.bsky.social '");
    $page->fill('@inbox-reply-input', '@second.bsky.social hi');
    onElement($page, '@inbox-reply-input', 'element.focus(); element.setSelectionRange(3, 3)');
    $page->keys('@inbox-reply-input', 'ArrowDown');
    letPageRun($page, 300);
    $page->assertSeeIn('@inbox-replying-to', '@second.bsky.social');

    onElement($page, '@inbox-reply-input', 'element.focus(); element.setSelectionRange(element.value.length, element.value.length)');
    $page->keys('@inbox-reply-input', 'ArrowDown');
    waitForText($page, '@inbox-replying-to', '@third.bsky.social');

    onElement($page, '@inbox-reply-input', 'element.focus(); element.setSelectionRange(0, 0)');
    $page->keys('@inbox-reply-input', 'ArrowUp');
    waitForText($page, '@inbox-replying-to', '@second.bsky.social');
    waitForState($page, '@inbox-reply-input', "element.value === '@second.bsky.social hi'");
    $page->assertNoJavaScriptErrors();
});

test('the list view shows a post once over a run of its comments and again when the post changes', function (): void {
    $this->comment->update(['platform_created_at' => now()->subMinutes(60)]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Second on launch', 'platform_created_at' => now()->subMinutes(30)]);
    RecountInboxConversation::execute($this->conversation);
    $other = createSecondInboxConversation($this->conversation, 'Another post');
    $other->messages()->update(['platform_created_at' => now()->subMinutes(90)]);
    RecountInboxConversation::execute($other);

    $page = visit(route('app.inbox.list.index', ['sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 3);
    waitForCount($page, '@inbox-subject-card', 2);
    expect(elementsMap($page, '@inbox-comment-card', "element.querySelector('[data-testid=\"inbox-subject-card\"]')?.textContent.includes('Another post') ?? null"))
        ->toBe([false, null, true]);
    $page->assertNoJavaScriptErrors();
});

test('details that can no longer load the post close and say so', function (): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->scheduled()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-subject-details', inViewport());
    $post->delete();
    $page->click('@inbox-subject-details');

    waitForText($page, '[data-sonner-toast]', __('inbox.conversation.post_failed'));
    $page->assertMissing("@post-details-{$post->id}")->assertNoJavaScriptErrors();
});

test('deleting the post from its details in the inbox deletes it after the confirmation', function (): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->scheduled()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-subject-details', inViewport());
    $page->click('@inbox-subject-details');
    waitForState($page, "@post-card-menu-details-{$post->id}", inViewport());
    $page->click("@post-card-menu-details-{$post->id}");
    waitForState($page, "@post-delete-details-{$post->id}", inViewport());
    $page->click("@post-delete-details-{$post->id}");
    waitForState($page, '@confirm-delete-action', inViewport());
    expect(Post::query()->whereKey($post->id)->exists())->toBeTrue();

    $page->click('@confirm-delete-action');
    waitForDatabase($page, fn (): bool => Post::query()->whereKey($post->id)->doesntExist());
    waitForGone($page, '@confirm-delete-modal');
    $page->assertNoJavaScriptErrors();
});

test('editing the post from its details in the inbox opens the composer', function (): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->scheduled()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-subject-details', inViewport());
    $page->click('@inbox-subject-details');
    waitForState($page, "@post-details-edit-{$post->id}", inViewport());
    $page->click("@post-details-edit-{$post->id}");

    waitForPath($page, route('app.posts.index', absolute: false));
    waitForQueryParameter($page, 'edit', $post->id);
    waitForOpen($page, '@post-composer-dialog');
    waitForText($page, '@post-composer-dialog', 'My launch post');
    $page->assertNoJavaScriptErrors();
});

test('resolving the last open comment of the open post turns its card in the list into a check', function (): void {
    $card = "@inbox-post-card-{$this->conversation->id}";

    $page = visit(route('app.inbox.conversations.show', $this->conversation))->resize(1280, 900);

    waitFor($page, $card);
    $page->assertMissing("[data-testid=\"inbox-post-card-{$this->conversation->id}\"] [data-testid=\"inbox-post-card-answered\"]");
    waitForState($page, '@inbox-resolve', inViewport());
    $page->click('@inbox-resolve');

    waitFor($page, "{$card} @inbox-post-card-answered");
    $page->assertNoJavaScriptErrors();
});

test('the post list draws the youtube logo whole and larger, and never fades it once every comment is answered', function (): void {
    $youtube = InboxConversation::factory()->create([
        'social_account_id' => SocialAccount::factory()->youtube()->create(['workspace_id' => $this->conversation->workspace_id])->id,
        'subject_text' => 'My video',
    ]);
    InboxMessage::factory()->for($youtube, 'conversation')->create(['resolved_at' => now()]);
    RecountInboxConversation::execute($youtube);
    $this->comment->update(['resolved_at' => now()]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index', ['status' => 'all']));

    waitForCount($page, '@inbox-post-card-logo', 2);
    $logos = collect(elementsMap($page, '@inbox-post-card-logo', "({ platform: element.querySelector('img').alt, width: element.getBoundingClientRect().width, height: element.getBoundingClientRect().height, faded: element.classList.contains('grayscale') })"))->keyBy('platform');

    expect($logos['YouTube'])->toMatchArray(['width' => 24, 'faded' => false])
        ->and($logos['YouTube']['width'] / $logos['YouTube']['height'])->toEqualWithDelta(256 / 180, 0.001)
        ->and($logos['Bluesky'])->toMatchArray(['width' => 20, 'height' => 20, 'faded' => true]);
    $page->assertNoJavaScriptErrors();
});

test('links in a comment open on their own in a new tab, without the punctuation that ends the sentence', function (): void {
    $this->comment->update(['body' => 'See https://example.com/one. And (https://example.com/two)!']);

    $page = visit(route('app.inbox.index'));

    waitForCount($page, '@inbox-message-body @inbox-message-link', 2);
    expect(elementsMap($page, '@inbox-message-body @inbox-message-link', "[element.getAttribute('href'), element.getAttribute('target'), element.textContent]"))->toBe([
        ['https://example.com/one', '_blank', 'https://example.com/one'],
        ['https://example.com/two', '_blank', 'https://example.com/two'],
    ]);
    $page->assertSeeIn('@inbox-message-body', 'See https://example.com/one. And (https://example.com/two)!')->assertNoJavaScriptErrors();
});

test('a linked post in the list view shows it is loading its details', function (): void {
    $post = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => 'My launch post']);
    $this->conversation->forceFill(['post_id' => $post->id])->save();

    $page = visit(route('app.inbox.list.index'));

    waitForState($page, '@inbox-subject-card', inViewport());
    holdRequests($page, 'GET');
    $page->click('@inbox-subject-card');
    waitForState($page, '@inbox-subject-card', "element.getAttribute('aria-busy') === 'true'");
    waitForState($page, '@inbox-subject-details-loading', inViewport());

    releaseHeldRequests($page);
    waitForState($page, "@post-details-actions-{$post->id}", inViewport());
    waitForGone($page, '@inbox-subject-details-loading');
    $page->assertNoJavaScriptErrors();
});
