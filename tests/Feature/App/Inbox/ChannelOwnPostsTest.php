<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Models\InboxConversation;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Inbox\ChannelOwnPosts;
use App\Support\Inbox\PlatformIdHash;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->threads()->create();
});

test('a post is the channel\'s own when TryPost has it, its analytics read it, or the inbox keeps comments under it', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'posted']);
    analyticsPublicationFor($this->account, ['remote_id' => 'measured']);
    analyticsPublicationFor($this->account, ['social_account_id' => null, 'social_account_key' => fake()->uuid(), 'remote_id' => 'left-by-a-disconnect']);
    InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'workspace_id' => $this->account->workspace_id,
        'kind' => ConversationKind::Comment,
        'platform_conversation_id' => 'commented',
        'platform_conversation_hash' => PlatformIdHash::hash('commented'),
        'post_id' => null,
    ]);
    analyticsPublicationFor($this->account, ['social_account_id' => null, 'platform_user_id' => 'someone-else', 'remote_id' => 'foreign']);

    $owned = ['posted', 'measured', 'left-by-a-disconnect', 'commented'];

    expect(ChannelOwnPosts::among($this->account, [...$owned, 'foreign', 'unknown'])->sort()->values()->all())->toBe(collect($owned)->sort()->values()->all())
        ->and(collect($owned)->every(fn (string $id): bool => ChannelOwnPosts::owns($this->account, $id)))->toBeTrue()
        ->and(ChannelOwnPosts::owns($this->account, 'foreign'))->toBeFalse()
        ->and(ChannelOwnPosts::owns($this->account, 'unknown'))->toBeFalse();
});
