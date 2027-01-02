<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Support\PostingSchedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;

/**
 * @return array{0: SocialAccount, 1: User}
 */
function composerPollChannel(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $schedule = PostingSchedule::empty();
    foreach (range(0, 6) as $day) {
        $schedule = $schedule->withTime($day, now()->utc()->addHours(6)->format('H:00'));
    }
    $channel = SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $workspace->id,
        'timezone' => 'UTC',
        'posting_schedule' => $schedule,
    ]);

    return [$channel, $user];
}

/**
 * Answers the AI card's poll, with the browser's own session, right after the
 * save and before the page the save redirects to.
 *
 * @return ArrayObject<int, int> the status of each poll answered
 */
function pollAiCardRightAfter(string $saveRoute): ArrayObject
{
    $polls = new ArrayObject;

    Event::listen(function (RequestHandled $event) use ($saveRoute, $polls): void {
        if (! $event->request->routeIs($saveRoute)) {
            return;
        }

        $session = collect($event->response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));
        $poll = Request::create(route('app.mcp.prompt.show'), cookies: [$session->getName() => $session->getValue()]);
        $poll->headers->set('Accept', 'application/json');

        $polls->append(app(Kernel::class)->handle($poll)->getStatusCode());
        app()->instance('request', $event->request);
    });

    return $polls;
}

test('a refused new post stays open with its text and the reason when the AI card polls before the page loads', function (): void {
    [$channel, $user] = composerPollChannel();
    SocialAccount::factory()->linkedin()->create(['workspace_id' => $channel->workspace_id]);
    $this->actingAs($user);

    $page = visit(route('app.posts.create'))->resize(1280, 900);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@mcp-prompt');
    pickComposerAccount($page, $channel);
    waitFor($page, "@composer-caption-{$channel->id}");
    $page->fill("@composer-caption-{$channel->id}", 'Do not lose this text');
    $channel->delete();
    $polls = pollAiCardRightAfter('app.posts.store');

    $page->click('@composer-save-draft');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@composer-errors');

    $page->assertVisible('@post-composer-dialog')
        ->assertVisible('@composer-errors')
        ->assertValue('@composer-base-content', 'Do not lose this text')
        ->assertNoJavaScriptErrors();
    expect($polls->getArrayCopy())->toBe([200])
        ->and(Post::count())->toBe(0);
});

test('a refused edit stays open with its text and the reason when the AI card polls before the page loads', function (): void {
    [$channel, $user] = composerPollChannel();
    $post = Post::factory()->forAccount($channel)->scheduled()->create(['user_id' => $user->id, 'content' => 'Before the edit']);
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $channel->workspace_id]);
    $post->labels()->attach($label);
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@mcp-prompt');
    waitForState($page, "@composer-caption-{$channel->id}", "element.value === 'Before the edit'");
    $page->fill("@composer-caption-{$channel->id}", 'Edited and refused');
    $label->delete();
    $polls = pollAiCardRightAfter('app.posts.update');

    $page->click('@composer-submit');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@composer-errors');

    $page->assertVisible('@post-composer-dialog')
        ->assertVisible('@composer-errors')
        ->assertValue("@composer-caption-{$channel->id}", 'Edited and refused')
        ->assertNoJavaScriptErrors();
    expect($polls->getArrayCopy())->toBe([200])
        ->and($post->refresh()->content)->toBe('Before the edit');
});

test('a post added to the queue still closes the composer and confirms it when the AI card polls before the page loads', function (): void {
    [$channel, $user] = composerPollChannel();
    $this->actingAs($user);

    $page = visit(route('app.posts.create'))->resize(1280, 900);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@mcp-prompt');
    pickComposerAccount($page, $channel);
    waitFor($page, "@composer-caption-{$channel->id}");
    $page->fill("@composer-caption-{$channel->id}", 'Straight to the queue');
    $polls = pollAiCardRightAfter('app.posts.store');

    $page->click('@composer-submit');
    waitFor($page, '@flash-success-toast');
    waitForGone($page, '@post-composer-dialog');

    $page->assertSeeIn('@flash-success-toast', 'Your post was added to the queue.')
        ->assertNoJavaScriptErrors();
    expect($polls->getArrayCopy())->toBe([200])
        ->and(Post::sole()->content)->toBe('Straight to the queue');
});
