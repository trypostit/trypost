<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;

test('the bluesky preview underlines whole handles and hashtags', function () {
    Http::fake();
    $user = workspaceOwner();
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->bluesky()->create(['workspace_id' => $user->current_workspace_id]);
    $post = Post::factory()->forAccount($account, ContentType::BlueskyPost)->create([
        'user_id' => $user->id,
        'content' => 'Hi .@alice.bsky.social tips@acme.com #black_friday #self-hosted #one,#two https://93.184.216.34/docs',
    ]);

    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post));
    waitForOpen($page, '@post-composer-dialog');
    waitForCount($page, '@bluesky-preview @preview-text-tag', 5);

    foreach (['@alice.bsky.social', '#black_friday', '#self-hosted', '#one', '#two'] as $tag) {
        waitForText($page, '@bluesky-preview @preview-text-tag', $tag);
    }

    waitForText($page, '@bluesky-preview @preview-text-link', '93.184.216.34/docs');
    waitForText($page, '@bluesky-preview @preview-text-text', 'tips@acme.com');

    $page->assertNoJavaScriptErrors();
});
