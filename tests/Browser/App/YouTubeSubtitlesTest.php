<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\YouTubeSubtitles;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::fake();
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->user = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($this->user->account);
    connectAiTo($this->user);
    $this->account = SocialAccount::factory()->youtube()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $this->actingAs($this->user);
});

function subtitleFile(string $name, string $content): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;
    file_put_contents($path, $content);

    return $path;
}

test('a subtitle file is picked, given a language, saved, and removed again', function () {
    $post = Post::factory()->forAccount($this->account, ContentType::YouTubeShort)->create(['user_id' => $this->user->id, 'content' => 'Morning']);
    $content = "1\n00:00:00,300 --> 00:00:01,500\nصباح الخير\n";

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@youtube-subtitles-choose');
    $page->attach('@youtube-subtitles-input', subtitleFile('morning.srt', $content));
    waitFor($page, '@youtube-subtitles-file');
    $page->assertSeeIn('@youtube-subtitles-file', 'morning.srt')
        ->assertSeeIn('@youtube-subtitles-language', 'English')
        ->click('@youtube-subtitles-language');
    waitFor($page, '@youtube-subtitles-language-ar');
    $page->click('@youtube-subtitles-language-ar');
    waitForGone($page, '[role="listbox"]');
    $page->assertSeeIn('@youtube-subtitles-language', 'Arabic')
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();

    expect(data_get($post->fresh()->meta, 'subtitles'))->toEqual(['language' => 'ar', 'content' => trim($content), 'file_name' => 'morning.srt']);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@youtube-subtitles-remove');
    $page->click('@youtube-subtitles-remove');
    waitFor($page, '@youtube-subtitles-choose');
    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->not->toHaveKey('subtitles');
});

test('a file without timing says what to choose instead and is not saved', function () {
    $post = Post::factory()->forAccount($this->account, ContentType::YouTubeShort)->create(['user_id' => $this->user->id, 'content' => 'Morning']);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@youtube-subtitles-choose');
    $page->attach('@youtube-subtitles-input', subtitleFile('notes.srt', 'Only words'));
    waitFor($page, '@youtube-subtitles-file');
    $page->click('@composer-save-draft');

    waitForText($page, '@composer-customization', __('posts.form.youtube.subtitles_invalid'));
    expect($post->fresh()->meta)->not->toHaveKey('subtitles');
});

test('a video whose subtitles youtube did not take shows it, with what to do in a popover', function () {
    $sent = fn (): Post => Post::factory()->forAccount($this->account, ContentType::YouTubeShort)->published()->create([
        'user_id' => $this->user->id,
        'platform_url' => 'https://www.youtube.com/shorts/abc',
    ]);
    $refused = $sent();
    YouTubeSubtitles::recordWarning($refused, ['status' => 403, 'reason' => 'forbidden']);
    $added = $sent();

    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    waitFor($page, "@post-subtitles-warning-{$refused->id}");
    waitFor($page, "@post-card-{$added->id}");
    $page->assertMissing("@post-subtitles-warning-{$added->id}")
        ->click("@post-subtitles-warning-{$refused->id}");
    waitForOpen($page, "@post-subtitles-warning-popover-{$refused->id}");

    $page->assertSeeIn("@post-subtitles-warning-popover-{$refused->id}", __('posts.publish.youtube_subtitles_warning.title'))
        ->assertSeeIn("@post-subtitles-warning-popover-{$refused->id}", __('posts.publish.youtube_subtitles_warning.description'))
        ->assertNoJavaScriptErrors();
});
