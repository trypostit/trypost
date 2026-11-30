<?php

declare(strict_types=1);

use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\SocialAccount\Platform;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\Telegram\TelegramConnectCode;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'trypost.platforms.telegram.bot_token' => 'TESTTOKEN',
        'trypost.platforms.telegram.bot_username' => 'TryPostBot',
        'trypost.platforms.telegram.webhook_secret' => 'shh-secret',
    ]);
    Http::fake();

    $this->admin = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->admin->account_id, 'user_id' => $this->admin->id]);
    $this->workspace->members()->attach($this->admin->id, membershipPivot('admin'));
    $this->link = ShareLink::factory()->for($this->workspace)->create(['created_by' => $this->admin->id]);
});

function shareLinkTelegramCode(ShareLink $link): array
{
    return test()->postJson(route('share.connect.store', ['token' => $link->token, 'platform' => 'telegram']))
        ->assertOk()
        ->json();
}

function postTelegramConnect(string $code, string $chatId = '-1001234567890'): void
{
    test()->withHeader('X-Telegram-Bot-Api-Secret-Token', 'shh-secret')->postJson(route('telegram.webhook'), [
        'channel_post' => [
            'message_id' => 5,
            'chat' => ['id' => (int) $chatId, 'title' => 'Client Channel', 'username' => 'clientchannel', 'type' => 'channel'],
            'text' => "/connect {$code}",
        ],
    ])->assertNoContent();
}

it('connects a telegram channel from a link code', function () {
    $code = shareLinkTelegramCode($this->link);

    expect(data_get(TelegramConnectCode::decode($code['code']), 'share_link_id'))->toBe($this->link->id);

    $this->getJson(route('share.telegram.show', ['token' => $this->link->token, 'nonce' => $code['nonce']]))
        ->assertJson(['status' => 'pending']);

    postTelegramConnect($code['code']);

    $account = SocialAccount::query()->sole();

    $this->getJson(route('share.telegram.show', ['token' => $this->link->token, 'nonce' => $code['nonce']]))
        ->assertJson(['status' => 'connected']);

    expect($account->share_link_id)->toBe($this->link->id)
        ->and($account->workspace_id)->toBe($this->workspace->id)
        ->and(session("share_links.{$this->link->id}.connected"))->toBe([$account->id]);
});

it('refuses a telegram chat already connected', function () {
    $existing = SocialAccount::factory()->for($this->workspace)->create([
        'platform' => Platform::Telegram,
        'platform_user_id' => '-1001234567890',
        'display_name' => 'Agency name',
    ]);
    $code = shareLinkTelegramCode($this->link);

    postTelegramConnect($code['code']);

    $this->getJson(route('share.telegram.show', ['token' => $this->link->token, 'nonce' => $code['nonce']]))
        ->assertJson(['status' => 'failed', 'reason' => 'identity_connected']);

    expect(SocialAccount::query()->count())->toBe(1)
        ->and($existing->fresh()->display_name)->toBe('Agency name');
});

it('ignores a code whose link was removed', function () {
    $code = shareLinkTelegramCode($this->link);
    RevokeShareLink::execute($this->link);

    postTelegramConnect($code['code']);

    $this->getJson(route('share.telegram.show', ['token' => $this->link->token, 'nonce' => $code['nonce']]))
        ->assertJson(['status' => 'failed', 'reason' => 'unavailable']);

    expect(SocialAccount::query()->count())->toBe(0);
});

it('only answers the status of a code this browser asked for', function () {
    $code = shareLinkTelegramCode($this->link);

    $this->flushSession();

    $this->getJson(route('share.telegram.show', ['token' => $this->link->token, 'nonce' => $code['nonce']]))
        ->assertNotFound();
});

it('keeps a link code no longer than the link', function () {
    $this->link->update(['expires_at' => now()->addMinutes(5)]);

    $code = shareLinkTelegramCode($this->link);

    expect(data_get(TelegramConnectCode::decode($code['code']), 'expires_at'))->toBe($this->link->expires_at->getTimestamp());
});
