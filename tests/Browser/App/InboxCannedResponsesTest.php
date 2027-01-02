<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\MessageDirection;
use App\Models\InboxCannedResponse;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
});

/**
 * @return array{0: User, 1: Workspace}
 */
function cannedResponsesOwnerAndWorkspace(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    return [$user->fresh(), $workspace];
}

/**
 * @return array{0: User, 1: InboxConversation, 2: InboxMessage}
 */
function cannedResponsesOwnerWithComment(): array
{
    $conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'body' => 'Love it',
        'author_name' => 'Maria Silva',
        'author_username' => 'maria.bsky.social',
    ]);
    RecountInboxConversation::execute($conversation);
    $user = $conversation->workspace->owner;
    $user->update(['current_workspace_id' => $conversation->workspace_id]);

    return [$user->fresh(), $conversation, $comment];
}

function cannedResponsesPlaceCaret(mixed $page, string $testId, int $position): void
{
    onElement($page, "@{$testId}", "element.focus(); element.setSelectionRange({$position}, {$position})");
}

function cannedResponsesOutboundCount(): int
{
    return InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count();
}

test('the settings page starts empty and creates, searches, edits and deletes canned responses', function (int $width, int $height): void {
    [$user] = cannedResponsesOwnerAndWorkspace();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'))->resize($width, $height);

    waitForState($page, '@canned-responses-empty', inViewport());
    $page->assertSeeIn('@canned-responses-empty', __('canned_responses.empty_title'))
        ->assertSeeIn('@canned-responses-empty', __('canned_responses.empty_description'))
        ->assertVisible('[data-testid="canned-responses-empty"] [data-testid="canned-responses-empty-illustration"]');

    $page->click('@canned-responses-empty-create');
    waitForState($page, '@create-canned-response-dialog', inViewport());
    waitForState($page, '@submit-canned-response', 'element.disabled');
    $page->assertSeeIn('@canned-response-counter', '0/1000');

    waitForState($page, '@canned-response-name', inViewport());
    $page->fill('@canned-response-name', 'Thanks');
    waitForState($page, '@submit-canned-response', 'element.disabled');
    $page->fill('@canned-response-content', 'Thanks, ');
    waitForText($page, '@canned-response-counter', '8/1000');
    $page->assertSeeIn('@canned-response-counter', '8/1000');

    waitForState($page, '@canned-response-variable-first_name', inViewport());
    $page->click('@canned-response-variable-first_name');
    waitForState($page, '@canned-response-content', "element.value === 'Thanks, {first_name}'");
    $page->assertValue('@canned-response-content', 'Thanks, {first_name}');

    waitForState($page, '@submit-canned-response', '!element.disabled && '.inViewport());
    $page->click('@submit-canned-response');
    waitForGone($page, '@create-canned-response-dialog');
    $page->assertMissing('@create-canned-response-dialog');

    $thanks = InboxCannedResponse::query()->sole();
    expect($thanks->content)->toBe('Thanks, {first_name}');
    waitForState($page, "@canned-response-row-{$thanks->id}", inViewport());
    $page->assertSeeIn("@canned-response-row-{$thanks->id}", 'Thanks, {first_name}');

    $refunds = InboxCannedResponse::factory()->create(['workspace_id' => $thanks->workspace_id, 'name' => 'Refunds', 'content' => 'Refunds take a week.']);
    $page->navigate(route('app.inbox.canned-responses.index'));
    waitForState($page, "@canned-response-row-{$refunds->id}", inViewport());

    waitForState($page, '@header-search-input', inViewport());
    $page->fill('@header-search-input', 'refund');
    waitForGone($page, "@canned-response-row-{$thanks->id}");
    $page->assertMissing("@canned-response-row-{$thanks->id}")->assertVisible("@canned-response-row-{$refunds->id}");
    $page->fill('@header-search-input', 'nothing like this');
    waitForState($page, '@canned-responses-no-results', inViewport());
    $page->assertVisible('@canned-responses-no-results');
    $page->clear('@header-search-input');
    waitForState($page, "@canned-response-row-{$thanks->id}", inViewport());

    waitForState($page, "@edit-canned-response-{$thanks->id}", inViewport());
    $page->click("@edit-canned-response-{$thanks->id}");
    waitForState($page, '@edit-canned-response-dialog', inViewport());
    waitForState($page, '@canned-response-name', "element.value === 'Thanks'");
    waitForState($page, '@submit-canned-response', 'element.disabled');
    $page->assertSeeIn('@submit-canned-response', __('canned_responses.edit.submit'));
    $page->fill('@canned-response-name', 'Thank you');
    waitForState($page, '@submit-canned-response', '!element.disabled && '.inViewport());
    $page->click('@submit-canned-response');
    waitForGone($page, '@edit-canned-response-dialog');
    waitForText($page, "@canned-response-row-{$thanks->id}", 'Thank you');
    expect($thanks->fresh()->name)->toBe('Thank you');

    $page->click("@edit-canned-response-{$thanks->id}");
    waitForState($page, '@cancel-canned-response', inViewport());
    $page->click('@cancel-canned-response');
    waitForGone($page, '@edit-canned-response-dialog');
    $page->assertMissing('@edit-canned-response-dialog');

    $page->click('@create-canned-response-button');
    waitForState($page, '@create-canned-response-dialog', inViewport());
    waitForState($page, '@canned-response-name', "element.value === ''");
    $page->assertSeeIn('@submit-canned-response', __('canned_responses.create.submit'))
        ->assertMissing('@edit-canned-response-dialog');
    $page->click('@cancel-canned-response');
    waitForGone($page, '@create-canned-response-dialog');

    waitForState($page, "@delete-canned-response-{$refunds->id}", inViewport());
    $page->click("@delete-canned-response-{$refunds->id}");
    waitForState($page, '@confirm-delete-modal', inViewport());
    $page->assertSeeIn('@confirm-delete-description', __('canned_responses.delete.description', ['name' => 'Refunds']));
    waitForState($page, '@confirm-delete-action', inViewport());
    $page->click('@confirm-delete-action');
    waitForGone($page, "@canned-response-row-{$refunds->id}");
    $page->assertMissing("@canned-response-row-{$refunds->id}")->assertNoJavaScriptErrors();

    expect($refunds->fresh()->trashed())->toBeTrue();
})->with([
    'desktop' => [1280, 800],
    'mobile' => [390, 844],
]);

test('the settings sidebar lists canned responses only for members who can reply in the inbox', function (): void {
    [$user, $workspace] = cannedResponsesOwnerAndWorkspace();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'))->resize(1280, 800);
    waitForState($page, '@settings-nav-canned-responses', inViewport());
    $page->click('@settings-nav-canned-responses');
    waitForState($page, '@canned-responses-empty', inViewport());
    $page->assertNoJavaScriptErrors();

    $member = workspaceMember($workspace, 'approval');
    connectAiTo($member);
    $this->actingAs($member);

    $page = visit(route('app.signatures.index'))->resize(1280, 800);
    waitFor($page, '@settings-nav-signatures');
    $page->assertMissing('@settings-nav-canned-responses')->assertNoJavaScriptErrors();
});

test('the comment reply box inserts a canned response at the caret with the commenter filled in', function (int $width, int $height): void {
    [$user, $conversation] = cannedResponsesOwnerWithComment();
    $thanks = InboxCannedResponse::factory()->create(['workspace_id' => $conversation->workspace_id, 'name' => 'Thanks', 'content' => 'Thanks {first_name} ({name}, {username})!', 'created_at' => now()]);
    $refunds = InboxCannedResponse::factory()->create(['workspace_id' => $conversation->workspace_id, 'name' => 'Refunds', 'content' => 'Refunds take a week.', 'created_at' => now()->subMinute()]);
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.index'))->resize($width, $height);

    waitForState($page, '@inbox-reply-input', "element.value === '@maria.bsky.social '");
    $page->fill('@inbox-reply-input', '@maria.bsky.social  See you');
    cannedResponsesPlaceCaret($page, 'inbox-reply-input', 19);

    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-popover', inViewport());
    waitForState($page, "@inbox-reply-canned-responses-item-{$thanks->id}", 'document.activeElement === element');
    $page->assertSeeIn('@inbox-reply-canned-responses-popover', __('canned_responses.title'))
        ->assertVisible("@inbox-reply-canned-responses-item-{$refunds->id}");

    $page->type('@inbox-reply-canned-responses-search', 'refund');
    waitForGone($page, "@inbox-reply-canned-responses-item-{$thanks->id}");
    $page->assertVisible("@inbox-reply-canned-responses-item-{$refunds->id}");
    $page->fill('@inbox-reply-canned-responses-search', 'zzz');
    waitForState($page, '@inbox-reply-canned-responses-no-results', inViewport());
    $page->assertVisible('@inbox-reply-canned-responses-no-results');
    $page->clear('@inbox-reply-canned-responses-search');
    waitForState($page, "@inbox-reply-canned-responses-item-{$thanks->id}", inViewport());

    $page->hover("@inbox-reply-canned-responses-item-{$thanks->id}");
    waitForState($page, "@inbox-reply-canned-responses-insert-{$thanks->id}", "getComputedStyle(element).opacity === '1'");
    $page->click("@inbox-reply-canned-responses-item-{$thanks->id}");

    $mention = '@maria.bsky.social ';
    $inserted = 'Thanks Maria (Maria Silva, @maria.bsky.social)!';
    $expected = "{$mention}{$inserted} See you";
    waitForGone($page, '@inbox-reply-canned-responses-popover');
    waitForState($page, '@inbox-reply-input', 'element.value === '.json_encode($expected));
    $page->assertValue('@inbox-reply-input', $expected);
    $caret = mb_strlen("{$mention}{$inserted}");
    waitForState($page, '@inbox-reply-input', "document.activeElement === element && element.selectionStart === {$caret}");
    expect(cannedResponsesOutboundCount())->toBe(0)
        ->and(InboxCannedResponse::query()->find($thanks->id)->content)->toBe('Thanks {first_name} ({name}, {username})!');
    $page->assertNoJavaScriptErrors();
})->with([
    'desktop' => [1280, 800],
    'mobile' => [390, 844],
]);

test('Enter on a canned response inserts it without sending, and Escape closes the picker', function (): void {
    [$user, $conversation] = cannedResponsesOwnerWithComment();
    $thanks = InboxCannedResponse::factory()->create(['workspace_id' => $conversation->workspace_id, 'name' => 'Thanks', 'content' => 'Thanks {first_name}!']);
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.index'))->resize(1280, 800);

    waitForState($page, '@inbox-reply-input', "element.value === '@maria.bsky.social '");
    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, "@inbox-reply-canned-responses-item-{$thanks->id}", 'document.activeElement === element');
    $page->keys("@inbox-reply-canned-responses-item-{$thanks->id}", 'Escape');
    waitForGone($page, '@inbox-reply-canned-responses-popover');
    $page->assertMissing('@inbox-reply-canned-responses-popover');

    $page->click('@inbox-reply-canned-responses');
    waitForState($page, "@inbox-reply-canned-responses-item-{$thanks->id}", 'document.activeElement === element');
    $page->keys("@inbox-reply-canned-responses-item-{$thanks->id}", 'Enter');
    waitForState($page, '@inbox-reply-input', "element.value === '@maria.bsky.social Thanks Maria!' && document.activeElement === element");
    $page->assertValue('@inbox-reply-input', '@maria.bsky.social Thanks Maria!');

    expect(cannedResponsesOutboundCount())->toBe(0);
    $page->assertMissing('@inbox-outbound-message')->assertNoJavaScriptErrors();
});

test('the picker starts empty, creates a canned response inline and links to settings', function (int $width, int $height): void {
    [$user] = cannedResponsesOwnerWithComment();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.index'))->resize($width, $height);

    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-empty', inViewport());
    $page->assertSeeIn('@inbox-reply-canned-responses-empty', __('canned_responses.empty_title'));

    waitForState($page, '@inbox-reply-canned-responses-empty-create', inViewport());
    $page->click('@inbox-reply-canned-responses-empty-create');
    waitForState($page, '@inbox-reply-canned-responses-form-name', inViewport().' && document.activeElement === element');
    waitForState($page, '@submit-inbox-reply-canned-responses-form', 'element.disabled');
    $page->fill('@inbox-reply-canned-responses-form-name', 'Welcome');
    $page->fill('@inbox-reply-canned-responses-form-content', 'Welcome, {first_name}!');
    waitForText($page, '@inbox-reply-canned-responses-form-counter', '22/1000');
    waitForState($page, '@submit-inbox-reply-canned-responses-form', '!element.disabled && '.inViewport());
    $page->click('@submit-inbox-reply-canned-responses-form');

    waitForState($page, '[data-testid^="inbox-reply-canned-responses-item-"]', inViewport());
    $created = InboxCannedResponse::query()->sole();
    expect($created->only(['name', 'content']))->toBe(['name' => 'Welcome', 'content' => 'Welcome, {first_name}!']);

    waitForState($page, "@inbox-reply-canned-responses-item-{$created->id}", inViewport());
    $page->click("@inbox-reply-canned-responses-item-{$created->id}");
    waitForState($page, '@inbox-reply-input', "element.value === '@maria.bsky.social Welcome, Maria!'");
    $page->assertValue('@inbox-reply-input', '@maria.bsky.social Welcome, Maria!');

    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-create', inViewport());
    $page->click('@inbox-reply-canned-responses-create');
    waitForState($page, '@cancel-inbox-reply-canned-responses-form', inViewport());
    $page->click('@cancel-inbox-reply-canned-responses-form');
    waitForState($page, '@inbox-reply-canned-responses-settings', inViewport());
    $page->click('@inbox-reply-canned-responses-settings');
    waitForPath($page, route('app.inbox.canned-responses.index', absolute: false));
    waitForState($page, "@canned-response-row-{$created->id}", inViewport());
    $page->assertPathIs(route('app.inbox.canned-responses.index', absolute: false))->assertNoJavaScriptErrors();
})->with([
    'desktop' => [1280, 800],
    'mobile' => [390, 844],
]);

test('a canned response created in the picker and deleted in settings is gone from the picker', function (): void {
    [$user] = cannedResponsesOwnerWithComment();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-empty-create', inViewport());
    $page->click('@inbox-reply-canned-responses-empty-create');
    waitForState($page, '@inbox-reply-canned-responses-form-name', inViewport());
    $page->fill('@inbox-reply-canned-responses-form-name', 'Welcome');
    $page->fill('@inbox-reply-canned-responses-form-content', 'Welcome!');
    waitForState($page, '@submit-inbox-reply-canned-responses-form', '!element.disabled && '.inViewport());
    $page->click('@submit-inbox-reply-canned-responses-form');
    waitForState($page, '[data-testid^="inbox-reply-canned-responses-item-"]', inViewport());
    $created = InboxCannedResponse::query()->sole();

    waitForState($page, '@inbox-reply-canned-responses-settings', inViewport());
    $page->click('@inbox-reply-canned-responses-settings');
    waitForState($page, "@delete-canned-response-{$created->id}", inViewport());
    $page->click("@delete-canned-response-{$created->id}");
    waitForState($page, '@confirm-delete-action', inViewport());
    $page->click('@confirm-delete-action');
    waitForGone($page, "@canned-response-row-{$created->id}");

    $page->back();
    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-empty', inViewport());
    $page->assertMissing("@inbox-reply-canned-responses-item-{$created->id}")
        ->assertPathIs(route('app.inbox.index', absolute: false))
        ->assertNoJavaScriptErrors();
});

test('the direct message composer inserts a canned response with the participant filled in', function (int $width, int $height): void {
    $account = SocialAccount::factory()->instagram()->create([
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    $thanks = InboxCannedResponse::factory()->create(['workspace_id' => $account->workspace_id, 'name' => 'Thanks', 'content' => 'Hi {first_name}, thanks for writing!']);
    $user = $account->workspace->owner;
    $user->update(['current_workspace_id' => $account->workspace_id]);
    connectAiTo($user->fresh());
    $this->actingAs($user->fresh());

    $conversation = InboxConversation::query()->sole();
    $page = visit(route('app.inbox.index', ['tab' => 'messages']))->resize($width, $height);

    waitForState($page, "@inbox-direct-message-card-{$conversation->id}", inViewport());
    $page->click("@inbox-direct-message-card-{$conversation->id}");
    waitForState($page, '@inbox-direct-message-window', "element.dataset.state === 'open'");
    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'See you');
    waitForState($page, '@inbox-direct-message-input', "element.value === 'See you'");
    cannedResponsesPlaceCaret($page, 'inbox-direct-message-input', 0);

    waitForState($page, '@inbox-direct-message-canned-responses', inViewport());
    $page->click('@inbox-direct-message-canned-responses');
    waitForState($page, '@inbox-direct-message-canned-responses-popover', inViewport());
    waitForState($page, "@inbox-direct-message-canned-responses-item-{$thanks->id}", 'document.activeElement === element');
    $page->type('@inbox-direct-message-canned-responses-search', 'thanks');
    waitForState($page, "@inbox-direct-message-canned-responses-item-{$thanks->id}", inViewport());
    $page->keys("@inbox-direct-message-canned-responses-item-{$thanks->id}", 'Enter');

    $inserted = 'Hi Ana, thanks for writing!';
    $expected = "{$inserted}See you";
    $caret = mb_strlen($inserted);
    waitForState($page, '@inbox-direct-message-input', 'element.value === '.json_encode($expected)." && document.activeElement === element && element.selectionStart === {$caret}");
    $page->assertValue('@inbox-direct-message-input', $expected);
    $page->assertMissing('@inbox-direct-message-counter');

    expect(cannedResponsesOutboundCount())->toBe(0);
    $page->assertNoJavaScriptErrors();
})->with([
    'desktop' => [1280, 800],
    'mobile' => [390, 844],
]);

test('a member who needs approval sees no canned responses page', function (): void {
    [, $workspace] = cannedResponsesOwnerAndWorkspace();
    $member = workspaceMember($workspace, 'approval');
    connectAiTo($member);
    $this->actingAs($member);

    $page = visit(route('app.inbox.canned-responses.index'));
    waitForCondition($page, "document.readyState === 'complete'");
    $page->assertMissing('@create-canned-response-button')->assertMissing('@canned-responses-empty');
});

test('a canned response the picker could not save says so and stays on the form', function (): void {
    [$user] = cannedResponsesOwnerWithComment();
    connectAiTo($user);
    $this->actingAs($user);
    $store = json_encode(route('app.inbox.canned-responses.store', absolute: false));

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->script(<<<JS
        (() => {
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                const refused = method.toUpperCase() === 'POST' && new URL(url, location.href).pathname === {$store};

                return open.call(this, method, refused ? 'http://127.0.0.1:9/' : url, ...rest);
            };
        })()
    JS);
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-empty-create', inViewport());
    $page->click('@inbox-reply-canned-responses-empty-create');
    waitForState($page, '@inbox-reply-canned-responses-form-name', inViewport());
    $page->fill('@inbox-reply-canned-responses-form-name', 'Welcome');
    $page->fill('@inbox-reply-canned-responses-form-content', 'Welcome, {first_name}!');
    waitForState($page, '@submit-inbox-reply-canned-responses-form', '!element.disabled');
    $page->click('@submit-inbox-reply-canned-responses-form');

    waitForText($page, '[role="alert"]', __('canned_responses.save_failed'));
    waitForState($page, '@inbox-reply-canned-responses-form-name', "element.value === 'Welcome'");
    waitForState($page, '@submit-inbox-reply-canned-responses-form', '!element.disabled');
    $page->assertMissing('[data-testid^="inbox-reply-canned-responses-item-"]')->assertNoJavaScriptErrors();
    expect(InboxCannedResponse::query()->exists())->toBeFalse();
});

test('a canned response past its limits cannot be saved and marks what is too long', function (): void {
    [$user] = cannedResponsesOwnerAndWorkspace();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'));

    waitForState($page, '@canned-responses-empty-create', inViewport());
    $page->click('@canned-responses-empty-create');
    waitForState($page, '@create-canned-response-dialog', inViewport());

    $page->fill('@canned-response-name', 'Thanks');
    $page->fill('@canned-response-content', str_repeat('a', 1001));
    waitForText($page, '@canned-response-counter', '1001/1000');
    waitForState($page, '@canned-response-content', "element.getAttribute('aria-invalid') === 'true'");
    waitForState($page, '@submit-canned-response', 'element.disabled');

    $page->fill('@canned-response-content', str_repeat('a', 1000));
    waitForText($page, '@canned-response-counter', '1000/1000');
    waitForState($page, '@canned-response-content', "element.getAttribute('aria-invalid') === 'false'");
    waitForState($page, '@submit-canned-response', '!element.disabled');

    $page->fill('@canned-response-name', str_repeat('n', 101));
    waitForState($page, '@canned-response-name', "element.getAttribute('aria-invalid') === 'true'");
    waitForState($page, '@submit-canned-response', 'element.disabled');

    $page->fill('@canned-response-name', str_repeat('n', 100));
    waitForState($page, '@canned-response-name', "element.getAttribute('aria-invalid') === 'false'");
    waitForState($page, '@submit-canned-response', '!element.disabled');
    $page->assertNoJavaScriptErrors();
    expect(InboxCannedResponse::query()->count())->toBe(0);
});

test('the reply field draws a tag under each variable it fills and follows edits', function (): void {
    [$user] = cannedResponsesOwnerAndWorkspace();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'));

    waitForState($page, '@canned-responses-empty-create', inViewport());
    $page->click('@canned-responses-empty-create');
    waitForState($page, '@canned-response-content', inViewport());

    $page->fill('@canned-response-content', 'Thanks {first_name}, see {foo}');
    waitForCount($page, '@canned-response-content-highlight', 1);
    waitForText($page, '@canned-response-content-highlight', '{first_name}');
    waitForText($page, '@canned-response-content-backdrop', 'Thanks {first_name}, see {foo}');

    $page->click('@canned-response-variable-username');
    waitForCount($page, '@canned-response-content-highlight', 2);

    $page->fill('@canned-response-content', 'Thanks {foo}');
    waitForCount($page, '@canned-response-content-highlight', 0);
    $page->assertNoJavaScriptErrors();
});

test('the settings list and the reply box picker draw each variable of a saved reply as a tag', function (): void {
    [$user, $conversation] = cannedResponsesOwnerWithComment();
    $thanks = InboxCannedResponse::factory()->create(['workspace_id' => $conversation->workspace_id, 'name' => 'Thanks', 'content' => 'Thanks {first_name}, see {foo} and {username}!']);
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'))->resize(1280, 800);

    waitForCount($page, "@canned-response-content-{$thanks->id}-highlight", 2);
    waitForText($page, "@canned-response-content-{$thanks->id}-highlight", '{first_name}');
    waitForText($page, "@canned-response-content-{$thanks->id}", 'Thanks {first_name}, see {foo} and {username}!');

    $page->navigate(route('app.inbox.index'));
    waitForState($page, '@inbox-reply-canned-responses', inViewport());
    $page->click('@inbox-reply-canned-responses');
    waitForState($page, '@inbox-reply-canned-responses-popover', inViewport());
    waitForCount($page, "@inbox-reply-canned-responses-content-{$thanks->id}-highlight", 2);
    $page->assertNoJavaScriptErrors();
});

test('a variable in the reply field is deleted, crossed and typed around as one block', function (): void {
    [$user] = cannedResponsesOwnerAndWorkspace();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.inbox.canned-responses.index'));

    waitForState($page, '@canned-responses-empty-create', inViewport());
    $page->click('@canned-responses-empty-create');
    waitForState($page, '@canned-response-content', inViewport());

    $page->fill('@canned-response-content', 'Obrigado pelo comentário, {first_name}!');
    $page->keys('@canned-response-content', ['Backspace', 'Backspace']);
    waitForState($page, '@canned-response-content', "element.value === 'Obrigado pelo comentário, '");
    waitForCount($page, '@canned-response-content-highlight', 0);

    $page->fill('@canned-response-content', 'Hi {name}!');
    cannedResponsesPlaceCaret($page, 'canned-response-content', 3);
    $page->keys('@canned-response-content', 'Delete');
    waitForState($page, '@canned-response-content', "element.value === 'Hi !'");

    $page->fill('@canned-response-content', 'Hi {name}!');
    cannedResponsesPlaceCaret($page, 'canned-response-content', 9);
    $page->keys('@canned-response-content', 'ArrowLeft');
    waitForState($page, '@canned-response-content', 'element.selectionStart === 3 && element.selectionEnd === 3');
    $page->keys('@canned-response-content', 'x');
    waitForState($page, '@canned-response-content', "element.value === 'Hi x{name}!'");

    $page->fill('@canned-response-content', 'Hi {name}!');
    waitForCount($page, '@canned-response-content-highlight', 1);
    [$field] = elementsMap($page, '@canned-response-content', '(({ left, top }) => ({ left, top }))(element.getBoundingClientRect())');
    [$variable] = elementsMap($page, '@canned-response-content-highlight', '(({ left, top, width, height }) => ({ x: left + width / 2, y: top + height / 2 }))(element.getBoundingClientRect())');
    $middle = ['x' => $variable['x'] - $field['left'], 'y' => $variable['y'] - $field['top']];
    $page->click('@canned-response-content', ['position' => $middle]);
    $page->keys('@canned-response-content', 'x');
    waitForState($page, '@canned-response-content', "['Hi x{name}!', 'Hi {name}x!'].includes(element.value)");
    $page->assertNoJavaScriptErrors();
});
