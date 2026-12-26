<?php

declare(strict_types=1);

use App\Enums\Post\CreatedVia;
use App\Enums\Post\Origin;
use App\Enums\Post\Status;
use App\Enums\PostHog\PostEvent;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackPostPublished;
use App\Models\Account;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    enablePostHog();

    $this->account = Account::factory()->create();
    $this->user = User::factory()->create(['account_id' => $this->account->id]);
    $this->account->update(['owner_id' => $this->user->id]);
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->user->id,
    ]);
});

test('job is queued on the posthog queue', function (): void {
    expect((new TrackPostPublished((string) Str::uuid()))->queue)->toBe('posthog');
});

test('group of three publishes one event', function (): void {
    Queue::fake();

    $groupId = (string) Str::uuid();
    $publishedAt = now()->subMinute()->startOfSecond();
    $posts = collect(['linkedin', 'x', 'facebook'])->map(fn (string $network) => Post::factory()
        ->{$network}()
        ->published()
        ->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'post_group_id' => $groupId,
            'created_via' => CreatedVia::Web,
            'published_at' => $publishedAt,
        ]));

    $posts->shuffle()->each(fn (Post $post) => (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class)));

    Queue::assertPushedOnce(SendEvent::class);
    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['event'] === PostEvent::Published->value
        && $job->payload['distinctId'] === (string) $this->user->id
        && $job->payload['properties']['post_group_id'] === $groupId
        && $job->payload['properties']['created_via'] === CreatedVia::Web->value
        && $job->payload['properties']['channels_count'] === 3
        && $job->payload['properties']['$groups']['account'] === (string) $this->account->id);
});

test('posts of a group settling in the same second emit one event', function (): void {
    Queue::fake();

    $groupId = (string) Str::uuid();
    $attributes = [
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => $groupId,
    ];
    $first = Post::factory()->linkedin()->publishing()->create($attributes);
    $second = Post::factory()->x()->publishing()->create($attributes);
    $settledAt = now()->startOfSecond();

    $second->forceFill(['status' => Status::Published, 'published_at' => $settledAt])->save();
    (new TrackPostPublished((string) $second->id))->handle(app(PostHogService::class));

    $first->forceFill(['status' => Status::Published, 'published_at' => $settledAt])->save();
    (new TrackPostPublished((string) $first->id))->handle(app(PostHogService::class));

    Queue::assertPushedOnce(SendEvent::class);
});

test('platforms lists every network the group targeted', function (): void {
    Queue::fake();

    $groupId = (string) Str::uuid();
    $attributes = [
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => $groupId,
    ];
    $first = Post::factory()->linkedin()->published()->create([...$attributes, 'published_at' => now()->subMinutes(3)]);
    $page = SocialAccount::factory()->linkedinPage()->create(['workspace_id' => $this->workspace->id]);
    Post::factory()->forAccount($page)->published()->create([...$attributes, 'published_at' => now()->subMinutes(2)]);
    Post::factory()->x()->failed()->create($attributes);

    (new TrackPostPublished((string) $first->id))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['properties']['platforms'] === [Platform::LinkedIn->network(), Platform::X->network()]
        && $job->payload['properties']['channels_count'] === 3);
});

test('is_first is true for the account first group and false after', function (): void {
    Queue::fake();

    Post::factory()->linkedin()->imported()->create(['workspace_id' => $this->workspace->id]);

    $firstGroup = Post::factory()->linkedin()->published()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => (string) Str::uuid(),
    ]);

    (new TrackPostPublished((string) $firstGroup->id))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['properties']['is_first'] === true);

    Queue::fake();

    $otherWorkspace = Workspace::factory()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->user->id,
    ]);
    $secondGroup = Post::factory()->x()->published()->create([
        'workspace_id' => $otherWorkspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => (string) Str::uuid(),
    ]);

    (new TrackPostPublished((string) $secondGroup->id))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['properties']['is_first'] === false);
});

test('is_first goes to exactly one group when two groups settle before either job runs', function (bool $sameSecond): void {
    Queue::fake();

    $publishedAt = now()->subMinute()->startOfSecond();
    $attributes = ['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id];

    $earlier = Post::factory()->linkedin()->published()->create([...$attributes, 'post_group_id' => (string) Str::uuid(), 'published_at' => $publishedAt]);
    $later = Post::factory()->x()->published()->create([...$attributes, 'post_group_id' => (string) Str::uuid(), 'published_at' => $sameSecond ? $publishedAt : $publishedAt->addSecond()]);

    (new TrackPostPublished((string) $later->id))->handle(app(PostHogService::class));
    (new TrackPostPublished((string) $earlier->id))->handle(app(PostHogService::class));

    $firsts = Queue::pushed(SendEvent::class)
        ->filter(fn (SendEvent $job): bool => $job->method === 'capture' && $job->payload['properties']['is_first'] === true);

    $expected = collect([$earlier, $later])->sortBy([['published_at', 'asc'], ['id', 'asc']])->first();

    expect($firsts)->toHaveCount(1)
        ->and($firsts->first()->payload['properties']['post_group_id'])->toBe($expected->post_group_id);
})->with([
    'a second apart' => [false],
    'in the same second' => [true],
]);

test('handle does not push when the post is missing or PostHog is disabled', function (): void {
    Queue::fake();

    (new TrackPostPublished((string) Str::uuid()))->handle(app(PostHogService::class));

    config(['services.posthog.api_key' => null]);

    $post = Post::factory()->linkedin()->published()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]);

    (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class));

    Queue::assertNotPushed(SendEvent::class);
});

test('a post without a group publishes once, keyed by its own id', function (): void {
    Queue::fake();

    $post = Post::factory()->linkedin()->published()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => null,
    ]);

    (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class));

    Queue::assertPushedOnce(SendEvent::class);
    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['properties']['post_group_id'] === null
        && $job->payload['properties']['channels_count'] === 1
        && $job->payload['properties']['platforms'] === [Platform::LinkedIn->network()]);

    Queue::fake();

    (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class));

    Queue::assertNothingPushed();
});

test('is_first ignores failed posts and posts published by other accounts', function (): void {
    Queue::fake();

    Post::factory()->x()->failed()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => (string) Str::uuid(),
    ]);
    Post::factory()->x()->published()->create(['post_group_id' => (string) Str::uuid()]);

    $post = Post::factory()->linkedin()->published()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'post_group_id' => (string) Str::uuid(),
    ]);

    (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job) => $job->payload['properties']['is_first'] === true);
});

test('a post without an author or imported from the network publishes no event', function (array $attributes): void {
    Queue::fake();

    $post = Post::factory()->linkedin()->published()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        ...$attributes,
    ]);

    (new TrackPostPublished((string) $post->id))->handle(app(PostHogService::class));

    Queue::assertNotPushed(SendEvent::class);
})->with([
    'without an author' => [['user_id' => null]],
    'imported' => [['origin' => Origin::Network]],
]);
