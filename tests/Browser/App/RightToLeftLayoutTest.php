<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\User\Locale;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

function rightToLeftOwner(Locale $locale): User
{
    $owner = User::factory()->create(['locale' => $locale]);
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    return $owner->fresh();
}

/**
 * @return array{left: float, right: float}
 */
function renderedTextEdges(mixed $page, string $selector): array
{
    return elementsMap($page, $selector, '(() => { const range = document.createRange(); range.selectNodeContents(element); const { left, right } = range.getBoundingClientRect(); return { left, right }; })()')[0];
}

test('a dialog title starts on the reading side, clear of the close button', function (Locale $locale, string $side): void {
    $this->actingAs(rightToLeftOwner($locale));

    $page = visit(route('app.members'));
    waitFor($page, '@invite-member-button');
    $page->click('@invite-member-button');
    waitForOpen($page, '@invite-member-dialog');

    $title = renderedTextEdges($page, '@invite-member-dialog [data-slot="dialog-title"]');
    $field = elementsMap($page, '@invite-email', '(({ left, right }) => ({ left, right }))(element.getBoundingClientRect())')[0];

    expect(abs($title[$side] - $field[$side]))->toBeLessThan(2);

    $page->assertNoJavaScriptErrors();
})->with([
    'Arabic' => [Locale::Arabic, 'right'],
    'English' => [Locale::English, 'left'],
]);

test('a table heading lines up with the column below it', function (Locale $locale, string $side): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $owner = rightToLeftOwner($locale);
    $instagram = SocialAccount::factory()->create([
        'workspace_id' => $owner->current_workspace_id,
        'platform' => Platform::Instagram,
    ]);
    $identity = [
        'workspace_id' => $instagram->workspace_id,
        'social_account_id' => $instagram->id,
        'social_account_key' => $instagram->id,
        'platform' => $instagram->platform,
        'network' => $instagram->platform->network(),
        'platform_user_id' => $instagram->platform_user_id,
    ];
    $yesterday = CarbonImmutable::yesterday('UTC');

    AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'date' => $yesterday->toDateString()]);
    $publication = AnalyticsPublication::factory()->create([...$identity, 'provider_published_at' => $yesterday->setTime(10, 0)]);
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $publication->id,
        'date' => $yesterday->toDateString(),
        'views_count' => 100,
    ]);

    $this->actingAs($owner);

    $page = visit(route('app.channels.insights', $instagram));
    waitFor($page, "@insights-posts-row-{$publication->id}");

    $heading = renderedTextEdges($page, '@insights-posts [data-slot="table-head"]');
    $cell = elementsMap($page, "@insights-posts-link-{$publication->id}", '(({ left, right }) => ({ left, right }))(element.getBoundingClientRect())')[0];

    expect(abs($heading[$side] - $cell[$side]))->toBeLessThan(2);

    $page->assertNoJavaScriptErrors();
})->with([
    'Arabic' => [Locale::Arabic, 'right'],
    'English' => [Locale::English, 'left'],
]);
