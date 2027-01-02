<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Enums\SocialAccount\Status;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Love it']);
    RecountInboxConversation::execute($this->conversation);
    $this->workspace = $this->conversation->workspace;
    $this->user = $this->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

/**
 * @return Collection<int, SocialAccount>
 */
function expiredInboxChannels(InboxConversation $conversation, int $count): Collection
{
    return collect(range(1, $count))->map(fn (int $number): SocialAccount => SocialAccount::factory()->instagram()->withInboxCommentScopes()->create([
        'workspace_id' => $conversation->workspace_id,
        'username' => "brand{$number}",
        'display_name' => "Brand {$number}",
        'status' => Status::TokenExpired,
    ]));
}

test('one channel to reconnect is one line with its reconnect link', function (): void {
    $channel = expiredInboxChannels($this->conversation, 1)->first();

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.comments', ['name' => '@brand1']));
    waitForState($page, "@inbox-reconnect-button-{$channel->id}", inViewport());
    $page->assertSeeIn("@inbox-reconnect-button-{$channel->id}", __('inbox.reconnect.button'))
        ->assertMissing('@inbox-notices-link')
        ->assertMissing('@inbox-notices-avatars')
        ->assertNoJavaScriptErrors();
});

test('several channels to reconnect are counted on one line and listed with their reconnect in See channels', function (): void {
    $channels = expiredInboxChannels($this->conversation, 2);
    $facebookPage = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'acmecoffee',
        'display_name' => 'Acme Coffee',
        'status' => Status::TokenExpired,
    ]);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', trans_choice('inbox.notices.reconnect_many', 3, ['count' => 3]));
    waitForCount($page, '@inbox-notices-avatars [data-slot="avatar"]', 3);
    $page->assertMissing('@inbox-notices-more')
        ->assertSeeIn('@inbox-notices-link', __('inbox.notices.see_channels'));

    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForState($page, '@inbox-notices-popover', inViewport());
    waitForCount($page, '@inbox-notices-list > li', 3);
    $channels->each(function (SocialAccount $channel) use ($page): void {
        waitForState($page, "@inbox-reconnect-button-{$channel->id}", inViewport());
        $page->assertAttribute("@inbox-notice-row-{$channel->id}", 'data-type', 'reconnect')
            ->assertSeeIn("@inbox-notice-name-{$channel->id}", $channel->display_name)
            ->assertSeeIn("@inbox-notice-handle-{$channel->id}", "@{$channel->username}");
    });
    waitForState($page, "@inbox-reconnect-button-{$facebookPage->id}", inViewport());
    $page->assertSeeIn("@inbox-notice-name-{$facebookPage->id}", 'Acme Coffee')
        ->assertMissing("@inbox-notice-handle-{$facebookPage->id}");
    $firstRow = "@inbox-notice-row-{$channels->first()->id}";
    waitForLayout($page, "{$firstRow} [data-testid=\"channel-avatar-badge\"]", "{$firstRow} [data-slot=\"avatar\"]", 'a.top < b.bottom && a.left < b.right && a.bottom > b.top && a.right > b.left');
    $page->assertDontSeeIn($firstRow, 'Instagram')->assertNoJavaScriptErrors();
});

test('a member sees who can reconnect the channels, and no reconnect anywhere', function (): void {
    $channels = expiredInboxChannels($this->conversation, 2);
    $member = workspaceMember($this->workspace);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', trans_choice('inbox.notices.reconnect_many_member', 2, ['count' => 2]));
    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForCount($page, '@inbox-notices-list > li', 2);
    $channels->each(function (SocialAccount $channel) use ($page): void {
        waitForState($page, "@inbox-notice-row-{$channel->id}", inViewport());
        $page->assertMissing("@inbox-reconnect-button-{$channel->id}");
    });
    $page->assertNoJavaScriptErrors();
});

test('a member with one channel to reconnect is told who can, with no link', function (): void {
    $channel = expiredInboxChannels($this->conversation, 1)->first();
    $member = workspaceMember($this->workspace);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one_member', ['name' => '@brand1']));
    $page->assertMissing("@inbox-reconnect-button-{$channel->id}")
        ->assertMissing('@inbox-notices-link')
        ->assertNoJavaScriptErrors();
});

test('a channel whose sync fails joins the reconnect ones as a channel that needs attention, with its own actions', function (): void {
    $expired = expiredInboxChannels($this->conversation, 1)->first();
    $failing = $this->conversation->socialAccount;
    InboxSyncState::factory()->create([
        'social_account_id' => $failing->id,
        'kind' => ConversationKind::Comment,
        'sync_error' => SyncError::PermissionMissing,
        'last_synced_at' => now()->subDay(),
    ]);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', trans_choice('inbox.notices.attention_many', 2, ['count' => 2]));
    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForState($page, "@inbox-notice-row-{$failing->id}", inViewport());
    $page->assertAttribute("@inbox-notice-row-{$failing->id}", 'data-type', 'sync_error')
        ->assertAttribute("@inbox-notice-row-{$failing->id}", 'data-category', 'permission_missing')
        ->assertSeeIn("@inbox-sync-error-reason-{$failing->id}", __('inbox.notices.reasons.permission_missing'))
        ->assertVisible("@inbox-sync-error-reconnect-{$failing->id}")
        ->assertVisible("@inbox-sync-error-dismiss-{$failing->id}")
        ->assertAttribute("@inbox-notice-row-{$expired->id}", 'data-type', 'reconnect')
        ->assertVisible("@inbox-reconnect-button-{$expired->id}");

    $page->click("@inbox-sync-error-dismiss-{$failing->id}");
    waitForGone($page, "@inbox-notice-row-{$failing->id}");
    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.comments', ['name' => '@brand1']));
    $page->assertNoJavaScriptErrors();
});

test('twenty channels show five avatars and the rest as a number, and their list scrolls inside the viewport', function (int $width): void {
    $channels = expiredInboxChannels($this->conversation, 20);

    $page = visit(route('app.inbox.index'))->resize($width, 800);

    waitForText($page, '@inbox-notices-text', trans_choice('inbox.notices.reconnect_many', 20, ['count' => 20]));
    waitForCount($page, '@inbox-notices-avatars [data-slot="avatar"]', 5);
    $page->assertSeeIn('@inbox-notices-more', '+15');

    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForState($page, '@inbox-notices-popover', inViewport());
    waitForCount($page, '@inbox-notices-list > li', 20);
    waitForState($page, '@inbox-notices-list', 'element.scrollHeight > element.clientHeight');

    $last = $channels->last();
    onElement($page, "@inbox-notice-row-{$last->id}", 'element.scrollIntoView({ block: "nearest" })');
    waitForState($page, "@inbox-reconnect-button-{$last->id}", inViewport());
    waitForState($page, '@inbox-notices-popover', inViewport());
    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1440, 'mobile' => 390]);

test('a Google Business profile to reconnect asks for its reviews', function (): void {
    SocialAccount::factory()->googleBusiness()->withInboxCommentScopes()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'My Cafe',
        'display_name' => 'My Cafe',
        'status' => Status::TokenExpired,
    ]);

    $page = visit(route('app.inbox.list.index'));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.reviews', ['name' => 'My Cafe']));
    $page->assertNoJavaScriptErrors();
});

test('a Bluesky channel without message access asks for an app password that allows direct messages', function (): void {
    $this->conversation->socialAccount->update(['username' => 'brand.bsky.social']);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.bluesky_message_access', ['name' => '@brand.bsky.social']));
    $page->assertNoJavaScriptErrors();
});

test('reconnect in the channel list starts the connect of that channel', function (string $notice): void {
    config()->set('trypost.platforms.threads.oauth_url', '');
    $status = $notice === 'reconnect' ? Status::TokenExpired : Status::Connected;
    $channels = SocialAccount::factory()->threads()->withInboxCommentScopes()->count(2)->create(['workspace_id' => $this->workspace->id, 'status' => $status]);
    $target = $channels->last();
    $button = "@inbox-reconnect-button-{$target->id}";

    if ($notice === 'sync_error') {
        InboxSyncState::factory()->create(['social_account_id' => $target->id, 'kind' => ConversationKind::Comment, 'sync_error' => SyncError::PermissionMissing]);
        $button = "@inbox-sync-error-reconnect-{$target->id}";
    }

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-notices-link', inViewport());
    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForState($page, $button, inViewport());
    $page->click($button);
    $authorize = Str::start(Uri::of(config('trypost.platforms.threads.oauth_url').'/oauth/authorize')->path(), '/');
    waitForPath($page, $authorize);
    $page->assertPathIs($authorize);
})->with(['reconnect', 'sync_error']);

test('reconnecting a channel from the inbox comes back to the same tab and filters', function (): void {
    $service = config('trypost.platforms.bluesky.default_service');
    Http::fake([
        "{$service}/xrpc/com.atproto.server.createSession" => Http::response([
            'emailConfirmed' => true,
            'did' => 'did:plc:inbox', 'handle' => 'inbox.bsky.social', 'accessJwt' => 'access', 'refreshJwt' => 'refresh',
        ]),
        "{$service}/xrpc/com.atproto.server.getSession" => Http::response(['did' => 'did:plc:inbox', 'handle' => 'inbox.bsky.social', 'emailConfirmed' => true]),
        "{$service}/xrpc/app.bsky.actor.getProfile*" => Http::response(['displayName' => 'Inbox Bluesky']),
    ]);
    $channel = SocialAccount::factory()->bluesky()->withInboxCommentScopes()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'did:plc:inbox',
        'username' => 'inbox.bsky.social',
        'status' => Status::TokenExpired,
    ]);
    $filters = ['tab' => 'comments', 'status' => 'resolved', 'sort' => 'oldest'];

    $page = visit(route('app.inbox.index', $filters))->resize(1280, 900);
    waitForState($page, "@inbox-reconnect-button-{$channel->id}", inViewport());
    $page->click("@inbox-reconnect-button-{$channel->id}");
    waitFor($page, '@bluesky-identifier');
    $page->type('@bluesky-identifier', 'inbox.bsky.social')
        ->type('@bluesky-password', 'xxxx-xxxx-xxxx-xxxx')
        ->click('@bluesky-submit');
    waitFor($page, '@connect-finish');
    $page->click('@connect-finish');

    waitForPath($page, route('app.inbox.index', absolute: false));
    waitForGone($page, "@inbox-reconnect-button-{$channel->id}");

    expect($page->script('Object.fromEntries(new URLSearchParams(location.search))'))->toEqual($filters)
        ->and($channel->fresh()->status)->toBe(Status::Connected);
    $page->assertNoJavaScriptErrors();
});
