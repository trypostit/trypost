<?php

declare(strict_types=1);

use App\Actions\Post\FinalizePostPublication;
use App\Actions\Post\UpdatePost;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RecurrenceFrequency;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\PublishPostTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Services\Social\Discord\DiscordClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery\MockInterface;

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00', 'UTC'));

    $this->user = User::factory()->create(['timezone' => 'UTC']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->channel = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::LinkedIn,
        'timezone' => 'UTC',
    ]);
});

function recurringPost(SocialAccount $channel, User $user, array $attributes = []): Post
{
    return Post::factory()->forAccount($channel)->create(array_merge([
        'user_id' => $user->id,
        'content' => 'A recurring caption',
        'status' => PostStatus::Scheduled,
        'schedule_mode' => ScheduleMode::Custom,
        'scheduled_at' => now()->addDays(2),
        'meta' => ['visibility' => 'public'],
    ], $attributes))->refresh();
}

function publishRecurringPost(Post $post, PublishStatus $status = PublishStatus::Published): void
{
    $post->forceFill(['status' => PostStatus::Publishing, 'publish_status' => $status])->save();

    app(FinalizePostPublication::class)->handle($post);
}

function nextOccurrence(Post $post): ?Post
{
    return Post::query()
        ->where('workspace_id', $post->workspace_id)
        ->whereKeyNot($post->id)
        ->with('labels')
        ->first();
}

test('a scheduled post can be made recurring', function (): void {
    $post = recurringPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->from(route('app.posts.index'))
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 2, 'frequency' => 'week', 'times' => 3])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner')
        ->assertRedirect(route('app.posts.index'));

    $post->refresh();

    expect($post->recurrence_interval)->toBe(2)
        ->and($post->recurrence_frequency)->toBe(RecurrenceFrequency::Week)
        ->and($post->recurrence_remaining)->toBe(3)
        ->and($post->isRecurring())->toBeTrue();
});

test('a recurrence can be changed and stopped', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 4,
    ]);

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'month', 'times' => 6])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->recurrence_frequency)->toBe(RecurrenceFrequency::Month)
        ->and($post->recurrence_remaining)->toBe(6);

    $this->actingAs($this->user)
        ->delete(route('app.posts.recurrence.destroy', $post))
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    expect($post->refresh()->isRecurring())->toBeFalse()
        ->and($post->recurrence_remaining)->toBeNull();
});

test('the recurrence rule is validated', function (array $payload, string $field): void {
    $post = recurringPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), $payload)
        ->assertSessionHasErrors($field);

    expect($post->refresh()->isRecurring())->toBeFalse();
})->with([
    'zero interval' => [['interval' => 0, 'frequency' => 'week', 'times' => 1], 'interval'],
    'interval above the max' => [['interval' => 366, 'frequency' => 'day', 'times' => 1], 'interval'],
    'unknown frequency' => [['interval' => 1, 'frequency' => 'hour', 'times' => 1], 'frequency'],
    'zero times' => [['interval' => 1, 'frequency' => 'week', 'times' => 0], 'times'],
    'times above the max' => [['interval' => 1, 'frequency' => 'day', 'times' => 101], 'times'],
]);

test('only scheduled posts can recur', function (PostStatus $status, bool $withTime): void {
    $post = recurringPost($this->channel, $this->user, [
        'status' => $status,
        'scheduled_at' => $withTime ? now()->addDay() : null,
    ]);

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'week', 'times' => 2])
        ->assertSessionHasErrors('post');

    expect($post->refresh()->isRecurring())->toBeFalse();
})->with([
    'draft' => [PostStatus::Draft, false],
    'draft with a time' => [PostStatus::Draft, true],
    'published' => [PostStatus::Published, true],
    'failed' => [PostStatus::Failed, true],
    'publishing' => [PostStatus::Publishing, true],
]);

test('the last occurrence must stay before 2038', function (): void {
    $post = recurringPost($this->channel, $this->user, ['scheduled_at' => CarbonImmutable::parse('2037-06-01 09:00', 'UTC')]);

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'year', 'times' => 1])
        ->assertSessionHasErrors('times');

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'month', 'times' => 6])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->recurrence_remaining)->toBe(6);
});

test('a member who needs approval cannot change a recurrence', function (): void {
    $requester = workspaceMember($this->workspace, 'approval');
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    $this->actingAs($requester)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'day', 'times' => 2])
        ->assertForbidden();

    expect($post->refresh()->recurrence_frequency)->toBe(RecurrenceFrequency::Week)
        ->and($post->recurrence_remaining)->toBe(2);
});

test('a member who needs approval can stop a recurrence', function (): void {
    $requester = workspaceMember($this->workspace, 'approval');
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    $this->actingAs($requester)
        ->delete(route('app.posts.recurrence.destroy', $post))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($post->refresh()->isRecurring())->toBeFalse()
        ->and($post->recurrence_remaining)->toBeNull();
});

test('a user outside the workspace cannot change or stop a recurrence', function (): void {
    $outsider = workspaceOutsider($this->workspace);
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    $this->actingAs($outsider)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'day', 'times' => 2])
        ->assertForbidden();

    $this->actingAs($outsider)
        ->delete(route('app.posts.recurrence.destroy', $post))
        ->assertForbidden();

    expect($post->refresh()->recurrence_frequency)->toBe(RecurrenceFrequency::Week);
});

test('a post of another workspace is not found', function (): void {
    $foreignChannel = SocialAccount::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);
    $post = recurringPost($foreignChannel, User::factory()->create());

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'day', 'times' => 2])
        ->assertNotFound();

    $this->actingAs($this->user)
        ->delete(route('app.posts.recurrence.destroy', $post))
        ->assertNotFound();
});

test('publishing a recurring post schedules exactly one next occurrence', function (RecurrenceFrequency $frequency, string $scheduledAt, string $expected): void {
    $this->travelTo(CarbonImmutable::parse($scheduledAt, 'UTC')->addMinutes(5));
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]);
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse($scheduledAt, 'UTC'),
        'recurrence_interval' => 1,
        'recurrence_frequency' => $frequency,
        'recurrence_remaining' => 3,
        'post_group_id' => '0190a3b2-0000-7000-8000-000000000001',
    ]);
    $post->labels()->attach($label);

    publishRecurringPost($post);

    $published = $post->refresh();
    $next = nextOccurrence($post);

    expect(Post::count())->toBe(2)
        ->and($published->status)->toBe(PostStatus::Published)
        ->and($published->isRecurring())->toBeFalse()
        ->and($next->status)->toBe(PostStatus::Scheduled)
        ->and($next->schedule_mode)->toBe(ScheduleMode::Custom)
        ->and($next->scheduled_at->toDateTimeString())->toBe($expected)
        ->and($next->content)->toBe('A recurring caption')
        ->and($next->recurrence_frequency)->toBe($frequency)
        ->and($next->recurrence_interval)->toBe(1)
        ->and($next->recurrence_remaining)->toBe(2)
        ->and($next->post_group_id)->not->toBeNull()
        ->and($next->post_group_id)->not->toBe($post->post_group_id)
        ->and($next->social_account_id)->toBe($this->channel->id)
        ->and($next->publish_status)->toBe(PublishStatus::Pending)
        ->and($next->meta)->toEqual(['visibility' => 'public'])
        ->and($next->labels->pluck('id')->all())->toBe([$label->id]);
})->with([
    'day' => [RecurrenceFrequency::Day, '2026-10-05 09:00', '2026-10-06 09:00:00'],
    'week' => [RecurrenceFrequency::Week, '2026-10-05 09:00', '2026-10-12 09:00:00'],
    'month' => [RecurrenceFrequency::Month, '2026-10-05 09:00', '2026-11-05 09:00:00'],
    'month end does not overflow' => [RecurrenceFrequency::Month, '2027-01-31 09:00', '2027-02-28 09:00:00'],
    'year' => [RecurrenceFrequency::Year, '2026-10-05 09:00', '2027-10-05 09:00:00'],
    'leap day year' => [RecurrenceFrequency::Year, '2028-02-29 09:00', '2029-02-28 09:00:00'],
]);

test('the next occurrence keeps a media item that has no row', function (): void {
    $legacy = ['id' => (string) Str::uuid(), 'path' => 'medias/gone.jpg', 'url' => 'https://cdn.test/gone.jpg', 'type' => 'image'];
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinutes(5),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 2,
    ]);
    $media = Media::factory()->ownedByPost($post)->stored()->create();
    $post->forceFill(['media' => [['id' => $media->id, 'path' => $media->path, 'url' => $media->url, 'type' => 'image'], $legacy]])->save();

    publishRecurringPost($post);

    $next = nextOccurrence($post);

    expect($next->media)->toHaveCount(2)
        ->and(data_get($next->media, '1'))->toEqual($legacy)
        ->and($next->ownedMedia()->count())->toBe(1);
});

test('the interval multiplies the step', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-05 09:05', 'UTC'));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse('2026-10-05 09:00', 'UTC'),
        'recurrence_interval' => 2,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->scheduled_at->toDateTimeString())->toBe('2026-10-19 09:00:00');
});

test('the series follows the channel time zone across daylight saving changes', function (string $channelZone, string $scheduledAt, string $now, string $expected): void {
    $this->user->update(['timezone' => 'America/Sao_Paulo']);
    $this->channel->update(['timezone' => $channelZone]);
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse($scheduledAt, $channelZone)->utc(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->scheduled_at->setTimezone($channelZone)->format('Y-m-d H:i'))->toBe($expected);
})->with([
    'new york, fall back' => ['America/New_York', '2026-10-30 09:00', '2026-10-30 13:05', '2026-11-06 09:00'],
    'lisbon, fall back' => ['Europe/Lisbon', '2026-10-21 10:00', '2026-10-21 09:05', '2026-10-28 10:00'],
    'lisbon, spring forward' => ['Europe/Lisbon', '2027-03-24 10:00', '2027-03-24 10:05', '2027-03-31 10:00'],
]);

test('the series follows the canonical zone of a channel stored with a legacy alias', function (): void {
    $year = now('UTC')->year + 1;
    $this->channel->update(['timezone' => 'Canada/East-Saskatchewan']);
    $start = CarbonImmutable::parse("{$year}-01-30 20:00", 'America/Regina');
    $this->travelTo($start->addMinutes(5));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => $start->utc(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Month,
        'recurrence_remaining' => 2,
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->scheduled_at->setTimezone('America/Regina')->format('Y-m-d H:i'))
        ->toBe(CarbonImmutable::parse("{$year}-02-01", 'America/Regina')->endOfMonth()->format('Y-m-d').' 20:00');
});

test('the last occurrence carries no rule and ends the series', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 1,
    ]);

    publishRecurringPost($post);

    $last = nextOccurrence($post);

    expect($last->isRecurring())->toBeFalse()
        ->and($last->recurrence_remaining)->toBeNull();

    $this->travelTo($last->scheduled_at->addMinute());
    publishRecurringPost($last);

    expect(Post::count())->toBe(2);
});

test('the next occurrence of a Discord post reads the channel name from the cached list', function (?array $cached, array $expected): void {
    $discord = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::Discord,
        'platform_user_id' => '999',
        'timezone' => 'UTC',
    ]);
    $this->mock(DiscordClient::class, function (MockInterface $client) use ($cached): void {
        $client->shouldReceive('cachedChannels')->andReturn($cached);
        $client->shouldNotReceive('channels');
    });
    $post = recurringPost($discord, $this->user, [
        'content_type' => ContentType::DiscordMessage,
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 3,
        'meta' => ['channel_id' => '111', 'channel_name' => 'old-name'],
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->meta)->toEqual($expected);
})->with([
    'cached list' => [[['id' => '111', 'name' => 'general']], ['channel_id' => '111', 'channel_name' => 'general']],
    'nothing cached' => [null, ['channel_id' => '111']],
]);

test('a retried settlement never creates a second occurrence', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 5,
    ]);

    publishRecurringPost($post);
    app(FinalizePostPublication::class)->handle($post->refresh());
    app(FinalizePostPublication::class)->handle($post->refresh());

    expect(Post::count())->toBe(2);
});

test('a failed post hands its recurrence to the next occurrence', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 5,
    ]);

    publishRecurringPost($post, PublishStatus::Failed);

    $next = nextOccurrence($post);

    expect($post->refresh()->status)->toBe(PostStatus::Failed)
        ->and($post->isRecurring())->toBeFalse()
        ->and(Post::count())->toBe(2)
        ->and($next->status)->toBe(PostStatus::Scheduled)
        ->and($next->scheduled_at->toDateTimeString())->toBe(now()->subMinute()->addWeek()->toDateTimeString())
        ->and($next->recurrence_remaining)->toBe(4);
});

test('retrying a failed occurrence never creates a second next occurrence', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 5,
    ]);

    publishRecurringPost($post, PublishStatus::Failed);
    publishRecurringPost($post->refresh());

    expect($post->refresh()->status)->toBe(PostStatus::Published)
        ->and(Post::count())->toBe(2);
});

test('a failure while scheduling the next occurrence keeps the rule for a later settlement', function (): void {
    Exceptions::fake();
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 5,
    ]);
    $failing = true;
    Post::creating(function () use (&$failing): void {
        if ($failing) {
            throw new RuntimeException('Storage unavailable');
        }
    });

    publishRecurringPost($post);

    Exceptions::assertReported(RuntimeException::class);
    expect($post->refresh()->status)->toBe(PostStatus::Published)
        ->and($post->isRecurring())->toBeTrue()
        ->and($post->recurrence_remaining)->toBe(5)
        ->and(Post::count())->toBe(1);

    $failing = false;
    publishRecurringPost($post);

    expect($post->refresh()->isRecurring())->toBeFalse()
        ->and(Post::count())->toBe(2)
        ->and(nextOccurrence($post)->recurrence_remaining)->toBe(4);
});

test('an anchor in the past catches up and consumes the skipped occurrences', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subDays(17),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 5,
    ]);

    publishRecurringPost($post);

    $next = nextOccurrence($post);

    expect($next->scheduled_at->toDateTimeString())->toBe(now()->subDays(17)->addWeeks(3)->toDateTimeString())
        ->and($next->recurrence_remaining)->toBe(2);
});

test('a catch-up past the remaining occurrences ends the series', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subDays(30),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    publishRecurringPost($post);

    expect(Post::count())->toBe(1)
        ->and($post->refresh()->isRecurring())->toBeFalse();
});

test('publishing now keeps the rhythm of the original time', function (): void {
    $scheduledAt = now()->addDays(3)->startOfMinute();
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => $scheduledAt,
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'publish_now'])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->status)->toBe(PostStatus::Publishing)
        ->and($post->recurrence_anchor_at->equalTo($scheduledAt))->toBeTrue();

    publishRecurringPost($post);

    expect(nextOccurrence($post)->scheduled_at->toDateTimeString())->toBe($scheduledAt->addWeek()->toDateTimeString());
});

test('publishing now from any entry point keeps the rhythm of the original time', function (Closure $publishNow): void {
    $scheduledAt = now()->addDays(3)->startOfMinute();
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => $scheduledAt,
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 2,
    ]);

    $publishNow($this, $post);

    expect($post->refresh()->status)->toBe(PostStatus::Publishing)
        ->and($post->recurrence_anchor_at?->equalTo($scheduledAt))->toBeTrue();

    publishRecurringPost($post);

    expect(nextOccurrence($post)->scheduled_at->toDateTimeString())->toBe($scheduledAt->addWeek()->toDateTimeString());
})->with([
    'composer' => [function ($test, Post $post): void {
        $test->actingAs($test->user)
            ->put(route('app.posts.update', $post), ['content_type' => ContentType::LinkedInPost->value, 'status' => 'publishing', 'content' => 'Now', 'scheduled_at' => null])
            ->assertSessionHasNoErrors();
    }],
    'mcp' => [function ($test, Post $post): void {
        TryPostServer::actingAs($test->user)
            ->tool(PublishPostTool::class, ['post_id' => $post->id])
            ->assertOk();
    }],
    'api' => [function ($test, Post $post): void {
        $token = createApiTestToken(['workspace' => $test->workspace])['plain_token'];

        $test->withHeaders(['Authorization' => "Bearer {$token}"])
            ->putJson(route('api.posts.update', $post), ['status' => 'publishing', 'scheduled_at' => null])
            ->assertOk();
    }],
]);

test('a monthly series keeps the day of the month it started on', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 09:05', 'UTC'));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse('2027-01-31 09:00', 'UTC'),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Month,
        'recurrence_remaining' => 3,
    ]);

    $dates = [];

    foreach (range(1, 3) as $step) {
        publishRecurringPost($post);
        $post = nextOccurrence($post);
        $dates[] = $post->scheduled_at->toDateTimeString();
        $this->travelTo($post->scheduled_at->addMinutes(5));
        Post::query()->whereKeyNot($post->id)->delete();
    }

    expect($dates)->toBe(['2027-02-28 09:00:00', '2027-03-31 09:00:00', '2027-04-30 09:00:00']);
});

test('a yearly series that starts on a leap day returns to it in leap years', function (): void {
    $this->travelTo(CarbonImmutable::parse('2028-02-29 09:05', 'UTC'));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse('2028-02-29 09:00', 'UTC'),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Year,
        'recurrence_remaining' => 4,
    ]);

    $dates = [];

    foreach (range(1, 4) as $step) {
        publishRecurringPost($post);
        $post = nextOccurrence($post);
        $dates[] = $post->scheduled_at->toDateString();
        $this->travelTo($post->scheduled_at->addMinutes(5));
        Post::query()->whereKeyNot($post->id)->delete();
    }

    expect($dates)->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

test('rescheduling an occurrence off the series moves the series to the new time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 09:05', 'UTC'));
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => CarbonImmutable::parse('2027-01-31 09:00', 'UTC'),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Month,
        'recurrence_remaining' => 3,
    ]);

    publishRecurringPost($post);
    $second = nextOccurrence($post);
    $post->delete();

    UpdatePost::execute($this->workspace, $second, [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => CarbonImmutable::parse('2027-03-03 10:00', 'UTC')->toIso8601String(),
    ], $this->user);
    $this->travelTo(CarbonImmutable::parse('2027-03-03 10:05', 'UTC'));
    publishRecurringPost($second->refresh());

    expect(nextOccurrence($second)->scheduled_at->toDateTimeString())->toBe('2027-04-03 10:00:00');
});

test('the 2038 ceiling is checked in the channel time zone', function (): void {
    $this->channel->update(['timezone' => 'America/New_York']);
    $post = recurringPost($this->channel, $this->user, ['scheduled_at' => CarbonImmutable::parse('2037-07-31 23:30', 'UTC')]);

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'month', 'times' => 5])
        ->assertSessionHasErrors('times');

    $this->actingAs($this->user)
        ->patch(route('app.posts.recurrence.update', $post), ['interval' => 1, 'frequency' => 'month', 'times' => 4])
        ->assertSessionHasNoErrors();
});

test('moving a recurring post to drafts clears its recurrence', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 3,
    ]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'draft'])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->status)->toBe(PostStatus::Draft)
        ->and($post->isRecurring())->toBeFalse()
        ->and($post->recurrence_remaining)->toBeNull();
});

test('editing a recurring post or its time keeps the rule', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 3,
    ]);

    UpdatePost::execute($this->workspace, $post, [
        'status' => PostStatus::Scheduled->value,
        'content' => 'Edited caption',
        'scheduled_at' => now()->addDays(5)->toIso8601String(),
    ], $this->user);

    expect($post->refresh()->content)->toBe('Edited caption')
        ->and($post->scheduled_at->toDateTimeString())->toBe(now()->addDays(5)->toDateTimeString())
        ->and($post->recurrence_frequency)->toBe(RecurrenceFrequency::Week)
        ->and($post->recurrence_remaining)->toBe(3);
});

test('deleting a recurring post ends the series', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 3,
    ]);

    $this->actingAs($this->user)
        ->delete(route('app.posts.destroy', $post))
        ->assertRedirect();

    expect(Post::count())->toBe(0);
});

test('occurrences of an approved series are scheduled without approval', function (): void {
    $requester = workspaceMember($this->workspace, 'approval', ['timezone' => 'UTC']);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 09:05', 'UTC'));
    $post = recurringPost($this->channel, $requester, [
        'scheduled_at' => CarbonImmutable::parse('2026-10-05 09:00', 'UTC'),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 2,
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->status)->toBe(PostStatus::Scheduled);
});

test('the next occurrence does not inherit the reactions of the published one', function (): void {
    $post = recurringPost($this->channel, $this->user, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 2,
    ]);
    $post->forceFill(['meta' => ['visibility' => 'public', 'reactions' => [['type' => '👍', 'count' => 3]]]])->save();

    publishRecurringPost($post);

    expect(nextOccurrence($post)->meta)->toEqual(['visibility' => 'public']);
});

test('an author who left the workspace hands the next occurrence to the workspace owner', function (): void {
    $author = workspaceMember($this->workspace);
    $post = recurringPost($this->channel, $author, [
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 2,
    ]);
    $this->workspace->members()->detach($author->id);

    publishRecurringPost($post);

    expect(nextOccurrence($post)->user_id)->toBe($this->user->id);
});

test('the next occurrence of a recurring poll keeps its poll', function (string $platform, ContentType $type, array $poll): void {
    $account = SocialAccount::factory()->{$platform}()->create(['workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $post = recurringPost($account, $this->user, [
        'content_type' => $type,
        'content' => 'Tabs or spaces?',
        'scheduled_at' => now()->subMinute(),
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Day,
        'recurrence_remaining' => 2,
        'meta' => ['poll' => $poll],
    ]);

    publishRecurringPost($post);

    expect(nextOccurrence($post))
        ->content_type->toBe($type)
        ->meta->toEqual(['poll' => $poll]);
})->with([
    'x' => ['x', ContentType::XPoll, ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60]],
    'mastodon' => ['mastodon', ContentType::MastodonPoll, ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60, 'multiple' => true, 'hide_totals' => true]],
    'threads' => ['threads', ContentType::ThreadsPoll, ['options' => ['Tabs', 'Spaces', 'Both']]],
]);
