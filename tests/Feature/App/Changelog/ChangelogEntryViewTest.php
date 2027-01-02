<?php

declare(strict_types=1);

use App\Enums\PostHog\ChangelogEvent;
use App\Jobs\PostHog\TrackChangelogEntryEvent;
use App\Models\ChangelogEntry;
use App\Models\ChangelogEntryView;
use App\Models\User;
use Illuminate\Support\Facades\Bus;

beforeEach(function (): void {
    config([
        'trypost.changelog.enabled' => true,
        'services.posthog.enabled' => true,
        'services.posthog.api_key' => 'phc_test',
    ]);
    Bus::fake();

    $this->user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $this->entry = ChangelogEntry::factory()->create(['title' => 'Music for reels']);
});

test('opening an entry records the view once and queues its PostHog event once', function (): void {
    $this->actingAs($this->user)
        ->post(route('app.changelog.views.store', $this->entry))
        ->assertNoContent();

    $this->actingAs($this->user)
        ->post(route('app.changelog.views.store', $this->entry))
        ->assertNoContent();

    expect(ChangelogEntryView::where('user_id', $this->user->id)->pluck('changelog_entry_id')->all())
        ->toBe([$this->entry->id]);

    Bus::assertDispatchedTimes(TrackChangelogEntryEvent::class, 1);
    Bus::assertDispatched(TrackChangelogEntryEvent::class, fn (TrackChangelogEntryEvent $job): bool => $job->viewId === ChangelogEntryView::sole()->id
        && $job->event === ChangelogEvent::EntryViewed);
});

test('an entry the user cannot see is not found', function (Closure $setup): void {
    $setup($this->entry);

    $this->actingAs($this->user)
        ->post(route('app.changelog.views.store', $this->entry))
        ->assertNotFound();

    expect(ChangelogEntryView::count())->toBe(0);
    Bus::assertNotDispatched(TrackChangelogEntryEvent::class);
})->with([
    'changelog turned off' => [fn () => config(['trypost.changelog.enabled' => false])],
    'published in the future' => [fn (ChangelogEntry $entry) => $entry->update(['published_on' => today()->addDay()])],
]);

test('an entry published before the user signed up can still be opened from the list', function (): void {
    $this->entry->update(['published_on' => today()->subDays(31)]);

    $this->actingAs($this->user)
        ->post(route('app.changelog.views.store', $this->entry))
        ->assertNoContent();

    expect(ChangelogEntryView::where('user_id', $this->user->id)->count())->toBe(1);
});

test('guests cannot record a view', function (): void {
    $this->post(route('app.changelog.views.store', $this->entry))->assertRedirect(route('login'));

    expect(ChangelogEntryView::count())->toBe(0);
});
