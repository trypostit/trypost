<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    enableInboxOnlyFor(Platform::X);

    $this->owner = workspaceOwner(['name' => 'Ana Owner']);
    $this->workspace = $this->owner->currentWorkspace;
    subscribeAccount($this->workspace->account);
    $this->channel = SocialAccount::factory()->x()->withDirectMessageScopes()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'brand',
        'token_expires_at' => null,
    ]);
    connectAiTo($this->owner->fresh());
});

function xInboxComment(SocialAccount $channel): InboxMessage
{
    $channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $channel->id,
        'platform_conversation_id' => '500',
        'platform_conversation_hash' => PlatformIdHash::hash('500'),
        'subject_text' => 'My launch post',
    ]);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => '501',
        'platform_message_hash' => PlatformIdHash::hash('501'),
        'author_username' => 'fan',
        'body' => 'Love it',
        'platform_url' => config('trypost.platforms.x.web').'/fan/status/501',
    ]);
    RecountInboxConversation::execute($conversation);

    return $comment;
}

test('the owner turns the X inbox on from the channel settings', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-toggle-switch');
    $page->assertMissing('@x-inbox-owner-only');

    $page->click('@x-inbox-toggle-switch');
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'true'");
    waitForDatabase($page, fn (): bool => filled($this->channel->fresh()->x_inbox_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('the owner turns the X inbox off from the channel settings', function (): void {
    $this->channel->forceFill(['x_inbox_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'true'");

    $page->click('@x-inbox-toggle-switch');
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false'");
    waitForDatabase($page, fn (): bool => blank($this->channel->fresh()->x_inbox_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('turning the X inbox on with an empty balance tells the owner the reads need funds', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-toggle-switch');
    $page->assertMissing('@x-inbox-unfunded');

    $page->click('@x-inbox-toggle-switch');
    waitFor($page, '@x-inbox-unfunded');

    $page->assertVisible('@x-inbox-unfunded-top-up')->assertNoJavaScriptErrors();
});

test('the X inbox balance notice goes away once funds land and the owner comes back', function (): void {
    $this->channel->forceFill(['x_inbox_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-unfunded');

    setSignedInWalletBalance(5_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@x-inbox-unfunded');
    $page->assertNoJavaScriptErrors();
});

test('the X inbox balance notice goes away as soon as the owner turns the inbox off', function (): void {
    $this->channel->forceFill(['x_inbox_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-unfunded');
    holdRequests($page, 'GET');

    $page->click('@x-inbox-toggle-switch');
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false' && !element.disabled");
    waitForDatabase($page, fn (): bool => blank($this->channel->fresh()->x_inbox_enabled_at));

    waitForGone($page, '@x-inbox-unfunded');
    $page->assertMissing('@x-inbox-unfunded-top-up')->assertNoJavaScriptErrors();
});

test('the switch is disabled while a save is in flight', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));

    holdRequests($page, 'PUT');

    $page->click('@x-inbox-toggle-switch');
    waitForState($page, '@x-inbox-toggle-switch', 'element.disabled');
    releaseHeldRequests($page);
    waitForState($page, '@x-inbox-toggle-switch', '!element.disabled');
    $page->assertNoJavaScriptErrors();
});

test('a server value that arrives while a save runs does not move the switch', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false'");
    holdRequests($page, 'PUT');

    $page->click('@x-inbox-toggle-switch');
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'true' && element.disabled");
    $this->channel->forceFill(['x_inbox_enabled_at' => now()])->save();
    reloadInertiaProps($page, ['channel']);
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();
    reloadInertiaProps($page, ['channel']);

    $page->assertAttribute('@x-inbox-toggle-switch', 'aria-checked', 'true');

    releaseHeldRequests($page);
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'true' && !element.disabled");
    waitForDatabase($page, fn (): bool => filled($this->channel->fresh()->x_inbox_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('a save the server refuses puts the switch back and says so', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-toggle-switch');
    $this->channel->forceFill(['platform' => Platform::LinkedIn])->save();

    $page->click('@x-inbox-toggle-switch');
    waitForText($page, '[data-sonner-toast]', __('channels.x_inbox.save_failed'));
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false' && !element.disabled");

    expect($this->channel->fresh()->x_inbox_enabled_at)->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('a save that never reaches the server puts the switch back and says so', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-toggle-switch');
    failPutRequests($page);

    $page->click('@x-inbox-toggle-switch');
    waitForText($page, '[data-sonner-toast]', __('channels.x_inbox.save_failed'));
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false' && !element.disabled");

    expect($this->channel->fresh()->x_inbox_enabled_at)->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('a member sees who can turn it on', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-owner-only');

    $page->assertVisible('@x-inbox-toggle')
        ->assertMissing('@x-inbox-toggle-switch')
        ->assertNoJavaScriptErrors();
});

test('the switch is hidden with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@channel-settings-page');

    $page->assertMissing('@x-inbox-toggle')->assertNoJavaScriptErrors();
});

test('the switch is hidden while every X inbox tab is off', function (): void {
    setInboxNetworksEnabled(false);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@channel-settings-page');

    $page->assertMissing('@x-inbox-toggle')->assertNoJavaScriptErrors();
});

test('the reply box of an X conversation is disabled with the balance warning when the wallet cannot cover a reply', function (): void {
    xInboxComment($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index'));
    waitFor($page, '@inbox-reply-x-balance-warning');

    $page->fill('@inbox-reply-input', '@fan thanks!');
    waitForState($page, '@inbox-reply-send', 'element.disabled');

    $page->assertVisible('@inbox-reply-x-balance-top-up')->assertNoJavaScriptErrors();
});

test('a funded reply box sends and warns about the price of a link', function (): void {
    xInboxComment($this->channel);
    $this->actingAs($this->owner->fresh());
    setSignedInWalletBalance(1_000_000);

    $page = visit(route('app.inbox.index'));
    waitFor($page, '@inbox-reply-input');
    $page->assertMissing('@inbox-reply-x-balance-warning')
        ->assertMissing('@inbox-reply-x-link-price');

    $page->fill('@inbox-reply-input', '@fan read acme.com');
    waitForText($page, '@inbox-reply-x-link-price', '$0.20');
    waitForState($page, '@inbox-reply-send', '!element.disabled');

    $page->assertNoJavaScriptErrors();
});

test('a member reads who can add funds in the reply box', function (): void {
    xInboxComment($this->channel);
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.inbox.index'));
    waitForText($page, '@inbox-reply-x-balance-warning', 'Ana Owner');

    $page->assertMissing('@inbox-reply-x-balance-top-up')->assertNoJavaScriptErrors();
});

test('the message box of an X conversation is disabled with the balance warning when the wallet cannot cover a message', function (): void {
    $this->channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $this->channel->id,
        'kind' => ConversationKind::DirectMessage,
        'platform_conversation_id' => '1-9',
        'platform_conversation_hash' => PlatformIdHash::hash('1-9'),
        'participant_username' => 'fan',
        'last_inbound_at' => now()->subHour(),
    ]);
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => '700',
        'platform_message_hash' => PlatformIdHash::hash('700'),
        'author_platform_id' => '9',
    ]);
    RecountInboxConversation::execute($conversation);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitFor($page, '@inbox-direct-message-x-balance-warning');

    $page->fill('@inbox-direct-message-input', 'Thanks for writing!');
    waitForState($page, '@inbox-direct-message-send', 'element.disabled');

    $page->assertNoJavaScriptErrors();
});

test('an unconfirmed reply offers no retry', function (): void {
    $comment = xInboxComment($this->channel);
    InboxMessage::factory()->outbound()->for($comment->conversation, 'conversation')->create([
        'parent_id' => $comment->id,
        'root_id' => $comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => DeliveryError::Unconfirmed,
    ]);
    $this->actingAs($this->owner->fresh());
    setSignedInWalletBalance(1_000_000);

    $page = visit(route('app.inbox.index'));
    waitForText($page, '@inbox-message-failed-reason', __('inbox.errors.delivery_unconfirmed', ['network' => 'X']));

    $page->assertMissing('@inbox-message-retry');
    $page->click('@inbox-comment-menu');
    waitForOpen($page, '@inbox-comment-menu-content');

    $page->assertMissing('@inbox-comment-retry')->assertNoJavaScriptErrors();
});

test('a channel inbox shows its messages tab and asks to reconnect when the channel has not granted direct messages', function (): void {
    $channel = SocialAccount::factory()->x()->withInboxCommentScopes()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'nodms',
        'token_expires_at' => null,
        'x_inbox_enabled_at' => now()->subHour(),
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.inbox', $channel));
    waitFor($page, '@inbox-tab-messages');

    $page->click('@inbox-tab-messages');
    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.message_access', ['name' => '@nodms']));
    waitFor($page, "@inbox-reconnect-button-{$channel->id}");
    $page->assertNoJavaScriptErrors();
});

function xInboxDirectConversation(SocialAccount $channel): InboxConversation
{
    $channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $channel->id,
        'kind' => ConversationKind::DirectMessage,
        'platform_conversation_id' => '1-9',
        'platform_conversation_hash' => PlatformIdHash::hash('1-9'),
        'participant_username' => 'fan',
        'last_inbound_at' => now()->subHour(),
    ]);
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => '700',
        'platform_message_hash' => PlatformIdHash::hash('700'),
        'author_platform_id' => '9',
    ]);
    RecountInboxConversation::execute($conversation);

    return $conversation;
}

test('a toggle the server never saves goes back and says so', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-toggle-switch');
    failPutRequests($page);

    $page->click('@x-inbox-toggle-switch');
    waitForText($page, '[data-sonner-toast]', __('channels.x_inbox.save_failed'));
    waitForState($page, '@x-inbox-toggle-switch', "element.getAttribute('aria-checked') === 'false' && !element.disabled");

    expect($this->channel->fresh()->x_inbox_enabled_at)->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('an unconfirmed direct message offers no retry', function (): void {
    $conversation = xInboxDirectConversation($this->channel);
    InboxMessage::factory()->outbound()->for($conversation, 'conversation')->create([
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => DeliveryError::Unconfirmed,
    ]);
    $this->actingAs($this->owner->fresh());
    setSignedInWalletBalance(1_000_000);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitForText($page, '@inbox-direct-message-failed-reason', __('inbox.errors.delivery_unconfirmed', ['network' => 'X']));

    $page->assertMissing('@inbox-direct-message-retry')->assertNoJavaScriptErrors();
});

test('the reply box warning goes away once funds land and the owner comes back', function (): void {
    xInboxComment($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index'));
    waitFor($page, '@inbox-reply-x-balance-warning');

    setSignedInWalletBalance(1_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@inbox-reply-x-balance-warning');
    $page->fill('@inbox-reply-input', '@fan thanks!');
    waitForState($page, '@inbox-reply-send', '!element.disabled');
    $page->assertNoJavaScriptErrors();
});

test('the reply box warning goes away once funds land while the owner stays on the page', function (): void {
    xInboxComment($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index'));
    waitFor($page, '@inbox-reply-x-balance-warning');

    setSignedInWalletBalance(1_000_000);

    waitForGone($page, '@inbox-reply-x-balance-warning');
    $page->assertNoJavaScriptErrors();
});

test('the message box warning goes away once funds land and the owner comes back', function (): void {
    xInboxDirectConversation($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));
    waitFor($page, '@inbox-direct-message-x-balance-warning');

    setSignedInWalletBalance(1_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@inbox-direct-message-x-balance-warning');
    $page->assertNoJavaScriptErrors();
});

test('an owner on the trial without a card is asked to subscribe in the reply box', function (): void {
    xInboxComment($this->channel);
    $this->workspace->account->subscriptions()->delete();
    $this->workspace->account->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.inbox.index'));
    waitFor($page, '@inbox-reply-x-balance-subscribe');

    $page->assertMissing('@inbox-reply-x-balance-top-up')
        ->assertSeeIn('@inbox-reply-x-balance-warning', __('inbox.x_balance.subscribe'))
        ->assertNoJavaScriptErrors();
});

test('coming back to the channel settings with both X notices short of funds reads the balance once', function (): void {
    $this->channel->forceFill(['x_inbox_enabled_at' => now(), 'x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-inbox-unfunded');
    waitFor($page, '@x-analytics-unfunded');
    $page->script(<<<'JS'
        (() => {
            const { setRequestHeader } = XMLHttpRequest.prototype;
            window.__balanceReloads = [];
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') window.__balanceReloads.push(String(value).split(',').sort());
                return setRequestHeader.call(this, name, value);
            };
        })()
    JS);

    setSignedInWalletBalance(5_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@x-inbox-unfunded');
    waitForGone($page, '@x-analytics-unfunded');
    expect($page->script('window.__balanceReloads'))->toBe([['walletStatus', 'xInboxUnfunded', 'xReadsUnfunded']]);
    $page->assertNoJavaScriptErrors();
});
