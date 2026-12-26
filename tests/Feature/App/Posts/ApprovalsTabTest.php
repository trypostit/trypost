<?php

declare(strict_types=1);

use App\Actions\Post\UpdatePost;
use App\Enums\Post\QueuePosition;
use App\Enums\Post\ScheduleMode;
use App\Enums\PostPlatform\ContentType;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00:00', 'UTC'));

    $this->owner = User::factory()->create(['timezone' => 'UTC']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->requester = workspaceMember($this->workspace, 'approval', ['timezone' => 'UTC']);
    $this->otherRequester = workspaceMember($this->workspace, 'approval', ['timezone' => 'UTC']);
    $this->channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function approvalsTabPost(SocialAccount $channel, User $author, array $attributes = []): Post
{
    return Post::factory()->forAccount($channel)->pendingApproval()->create(array_merge([
        'user_id' => $author->id,
    ], $attributes));
}

test('approvers count and list every pending post, timed first then unscheduled', function (): void {
    $later = approvalsTabPost($this->channel, $this->requester, ['scheduled_at' => now()->addDays(2)]);
    $sooner = approvalsTabPost($this->channel, $this->otherRequester, ['scheduled_at' => now()->addDay()]);
    $queued = approvalsTabPost($this->channel, $this->requester, [
        'scheduled_at' => null,
        'schedule_mode' => ScheduleMode::Queue,
        'approval_queue_position' => QueuePosition::Next,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.posts.index', ['tab' => 'approvals']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'approvals')
            ->where('counts.approvals', 3)
            ->where('counts.queue', 0)
            ->where('counts.drafts', 0)
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 3)
                ->where('posts.data.0.id', $sooner->id)
                ->where('posts.data.1.id', $later->id)
                ->where('posts.data.2.id', $queued->id)
                ->where('posts.data.2.approval_queue_position', 'next')
                ->where('posts.data.2.user.name', $this->requester->name)));
});

test('requesters only count and see their own pending posts', function (): void {
    $own = approvalsTabPost($this->channel, $this->requester);
    approvalsTabPost($this->channel, $this->otherRequester);

    $this->actingAs($this->requester)
        ->get(route('app.posts.index', ['tab' => 'approvals']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.approvals', 1)
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.id', $own->id)));
});

test('the approvals count follows the channel scope', function (): void {
    $other = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    approvalsTabPost($this->channel, $this->requester);
    approvalsTabPost($other, $this->requester);

    $this->actingAs($this->owner)
        ->get(route('app.channels.publish', $this->channel))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('counts.approvals', 1));
});

test('pending posts never show in the queue or drafts tabs', function (): void {
    approvalsTabPost($this->channel, $this->requester);

    $this->actingAs($this->owner)
        ->get(route('app.posts.index', ['tab' => 'drafts']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('hasData', false)->has('posts.data', 0));

    $this->get(route('app.posts.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'queue')->where('hasData', false)->has('posts.data', 0));
});

test('a notes link to a pending post opens the approvals tab', function (): void {
    $post = approvalsTabPost($this->channel, $this->requester);

    $this->actingAs($this->owner)
        ->get(route('app.posts.index', ['notes' => $post->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'approvals'));
});

test('a requester sees in approvals the scheduled post they sent back for approval', function (): void {
    $scheduled = Post::factory()->forAccount($this->channel, ContentType::LinkedInPost)->scheduled()->create(['user_id' => $this->owner->id]);

    UpdatePost::execute($this->workspace, $scheduled, ['status' => 'scheduled', 'content' => 'Typo fixed'], $this->requester);

    $this->actingAs($this->requester)
        ->get(route('app.posts.index', ['tab' => 'approvals']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.approvals', 1)
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.id', $scheduled->id)));

    $this->actingAs($this->otherRequester)
        ->get(route('app.posts.index', ['tab' => 'approvals']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.approvals', 0)
            ->where('hasData', false)
            ->has('posts.data', 0));
});

test('a requester does not see another member\'s request when it was edited by someone else', function (): void {
    approvalsTabPost($this->channel, $this->requester, ['approval_requested_by' => $this->otherRequester->id]);

    $this->actingAs($this->requester)
        ->get(route('app.posts.index', ['tab' => 'approvals']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.approvals', 0)
            ->where('hasData', false)
            ->has('posts.data', 0));
});

test('a requester deep link to someone else\'s pending post reveals nothing', function (string $link): void {
    $foreign = approvalsTabPost($this->channel, $this->otherRequester);

    $this->actingAs($this->requester)
        ->get(route('app.posts.index', [$link => $foreign->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'queue')
            ->where('counts.approvals', 0)
            ->where('openPostDetails', null)
            ->where('hasData', false)
            ->has('posts.data', 0));
})->with(['notes', 'post']);
