<?php

declare(strict_types=1);

use App\Enums\Facebook\AiLabelFailure;
use App\Enums\PostPlatform\ContentType;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\FacebookAiLabel;
use Illuminate\Support\Facades\Queue;

test('a post whose AI label Facebook did not take shows it under its time, with what to do in a popover', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $user = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    connectAiTo($user);
    $account = SocialAccount::factory()->facebook()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);

    $sentPost = fn (int $hoursAgo): Post => Post::factory()->forAccount($account, ContentType::FacebookPost)->published()->create([
        'user_id' => $user->id,
        'platform_url' => 'https://www.facebook.com/page_1',
        'published_at' => now()->subHours($hoursAgo),
    ]);
    $refused = $sentPost(1);
    FacebookAiLabel::recordWarning($refused, AiLabelFailure::Refused);
    $labeled = $sentPost(2);

    $this->actingAs($user);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-facebook-ai-label-warning-{$refused->id}");
    waitFor($page, "@post-card-{$labeled->id}");

    $page->assertSeeIn("@post-facebook-ai-label-warning-{$refused->id}", __('posts.publish.facebook_ai_label_warning.badge'))
        ->assertMissing("@post-facebook-ai-label-warning-{$labeled->id}");

    $page->click("@post-facebook-ai-label-warning-{$refused->id}");
    waitForOpen($page, "@post-facebook-ai-label-warning-popover-{$refused->id}");

    $page->assertSeeIn("@post-facebook-ai-label-warning-popover-{$refused->id}", __('posts.publish.facebook_ai_label_warning.title'))
        ->assertSeeIn("@post-facebook-ai-label-warning-popover-{$refused->id}", __('posts.publish.facebook_ai_label_warning.description'))
        ->assertNoJavaScriptErrors();
});
