<?php

declare(strict_types=1);

use App\Enums\User\Goal;
use App\Enums\User\Locale;
use App\Enums\User\Persona;
use App\Enums\User\PreviousSoftware;
use App\Models\Offer;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Str;

function welcomePlanVisibleReview(mixed $page): ?string
{
    return $page->script(<<<'JS'
        document.querySelector('[data-testid^="welcome-plan-review-"]:not([aria-hidden="true"])')?.dataset.testid
    JS);
}

function waitForWelcomePlanReviewOtherThan(mixed $page, string $testId): ?string
{
    return $page->script(<<<JS
        (async () => {
            for (let i = 0; i < 100; i++) {
                const visible = document.querySelector('[data-testid^="welcome-plan-review-"]:not([aria-hidden="true"])')?.dataset.testid;
                if (visible !== '{$testId}') return visible;
                await new Promise((resolve) => setTimeout(resolve, 100));
            }
        })()
    JS);
}

function welcomePlanVisibleReviewAfter(mixed $page, int $milliseconds): ?string
{
    return $page->script(<<<JS
        (async () => {
            await new Promise((resolve) => setTimeout(resolve, {$milliseconds}));
            return document.querySelector('[data-testid^="welcome-plan-review-"]:not([aria-hidden="true"])')?.dataset.testid;
        })()
    JS);
}

/**
 * @return array{active: list<float|int>, inactive: list<float|int>}|string
 */
function waitForWelcomePlanReviewerOpacities(mixed $page): array|string
{
    return $page->script(<<<'JS'
        (async () => {
            const opacityOf = (button) => Number(getComputedStyle(button).opacity);
            for (let i = 0; i < 40; i++) {
                const buttons = [...document.querySelectorAll('[data-testid^="welcome-plan-reviewer-"]')];
                const active = buttons.filter((button) => button.getAttribute('aria-pressed') === 'true').map(opacityOf);
                const inactive = buttons.filter((button) => button.getAttribute('aria-pressed') !== 'true').map(opacityOf);
                if (active[0] === 1 && inactive.every((value) => value === 0.5)) {
                    return { active, inactive: [...new Set(inactive)] };
                }
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            return 'not settled';
        })()
    JS);
}

/**
 * @return list<string>
 */
function welcomePlanTestIdsStartingWith(mixed $page, string $prefix): array
{
    return $page->script(<<<JS
        [...document.querySelectorAll('[data-testid^="{$prefix}"]')].map((element) => element.dataset.testid)
    JS);
}

/**
 * @return list<string>
 */
function welcomePlanFeatureIconClasses(mixed $page, string $labelTestId): array
{
    return $page->script(<<<JS
        [...(document.querySelector('[data-testid="{$labelTestId}"]')?.closest('li')?.querySelector('svg')?.classList ?? [])]
    JS);
}

/**
 * @return list<int>
 */
function welcomePlanFeatureIconWidths(mixed $page, string $listTestId): array
{
    return $page->script(<<<JS
        [...document.querySelectorAll('[data-testid="{$listTestId}"] ul > li > svg')].map((icon) => Math.round(icon.getBoundingClientRect().width))
    JS);
}

function welcomePlanLastFeatureLabelTestId(mixed $page, string $listTestId): ?string
{
    return $page->script(<<<JS
        [...document.querySelectorAll('[data-testid="{$listTestId}"] ul > li')].at(-1)?.querySelector('[data-testid^="plan-feature-label-"]')?.dataset.testid
    JS);
}

/**
 * @return array{scrolls: bool, quoteVisible: bool}
 */
function welcomePlanPhoneLayout(mixed $page): array
{
    return $page->script(<<<'JS'
        ({
            scrolls: document.documentElement.scrollHeight > window.innerHeight,
            quoteVisible: document.querySelector('[data-testid^="welcome-plan-review-"]:not([aria-hidden="true"])')?.getClientRects().length > 0,
        })
    JS);
}

function welcomePlanFocus(mixed $page, string $testId): void
{
    $page->script(<<<JS
        document.querySelector('[data-testid="{$testId}"]').focus()
    JS);
}

function welcomePlanStallRequests(mixed $page): void
{
    $page->script(<<<'JS'
        XMLHttpRequest.prototype.send = function () {};
    JS);
}

/**
 * @return array{spinner: bool, disabled: bool}
 */
function waitForWelcomePlanButtonSpinner(mixed $page, string $testId): array
{
    return $page->script(<<<JS
        (async () => {
            const button = document.querySelector('[data-testid="{$testId}"]');
            for (let i = 0; i < 50; i++) {
                if (button.querySelector('[role="status"]')) return { spinner: true, disabled: button.disabled };
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            return { spinner: false, disabled: button.disabled };
        })()
    JS);
}

function welcomeOwnerOnPlanStep(): User
{
    $user = User::factory()->create();
    $user->update([
        'persona' => Persona::Agency->value,
        'goals' => [Goal::SaveTime->value],
        'previous_software' => PreviousSoftware::Buffer->value,
    ]);

    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user->fresh();
}

test('the plan step shows the free trial offer, what is included and the G2 rating', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = welcomeOwnerOnPlanStep();
    $user->account->offers()->attach(Offer::factory()->freeTrial()->create(), ['claimed_at' => now()]);
    $this->actingAs($user);

    $page = visit(route('app.welcome.plan'));

    waitFor($page, '@plan-card-channels');
    waitForWebFonts($page);
    waitFor($page, '@welcome-plan-reviews');
    waitForWebFonts($page);
    waitFor($page, '@welcome-plan-continue');
    waitForWebFonts($page);

    $page->assertRoute('app.welcome.plan')
        ->assertSee('Activate your account')
        ->assertSee('Connect your channels and schedule your first post today.')
        ->assertMissing('@plan-card-workspaces')
        ->assertSeeIn('@plan-price-channels', 'Free')
        ->assertSeeIn('@plan-price-suffix-channels', 'for 7 days, up to 5 channels')
        ->assertSeeIn('@plan-price-original-channels', '$19/month')
        ->assertMissing('@plan-price-unit-channels')
        ->assertVisible('@plan-networks-info-channels')
        ->assertSeeIn('@welcome-plan-continue', 'Start free trial')
        ->assertSeeIn('@welcome-plan-terms', 'Cancel anytime')
        ->assertSeeIn('@plan-price-extra-channels-channels', '+3/month per extra channel')
        ->assertMissing('@welcome-plan-offer')
        ->assertVisible('@welcome-step-plan')
        ->assertNoJavaScriptErrors();

    $page->assertCount('[data-testid^="welcome-plan-reviewer-"]', 5);

    $features = array_map(
        fn (string $testId): string => Str::after($testId, 'plan-feature-label-channels-'),
        welcomePlanTestIdsStartingWith($page, 'plan-feature-label-channels-'),
    );

    expect(welcomePlanFeatureIconClasses($page, 'plan-feature-label-channels-analytics'))->toContain('tabler-icon-trending-up')
        ->and(welcomePlanFeatureIconClasses($page, 'plan-feature-label-channels-mcp'))->toContain('tabler-icon-settings-ai')
        ->and(welcomePlanFeatureIconWidths($page, 'plan-feature-list-channels'))->each->toBe(20)
        ->and($features)->toBe(['networks_all', 'channels', 'ideas', 'ai', 'calendar', 'analytics', 'mcp', 'repurpose', 'team']);

    $page->assertSeeIn('@plan-feature-label-channels-team', 'Unlimited team members')
        ->assertSeeIn('@plan-feature-label-channels-networks_all', 'All social networks included')
        ->assertSeeIn('@plan-feature-label-channels-analytics', 'Advanced analytics')
        ->assertSeeIn('@plan-feature-label-channels-ideas', 'Content planning')
        ->assertVisible('@plan-feature-info-channels-ideas');
});

test('the plan step shows the full price without an offer, even when a trial offer exists', function (): void {
    config(['trypost.self_hosted' => false]);
    Offer::factory()->freeTrial()->create();

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-continue');
    waitForWebFonts($page);

    $page->assertSeeIn('@plan-price-channels', '$19')
        ->assertSeeIn('@plan-price-unit-channels', '/month')
        ->assertMissing('@plan-price-original-channels')
        ->assertSeeIn('@plan-price-suffix-channels', 'up to 5 channels')
        ->assertSeeIn('@welcome-plan-continue', 'Activate my account')
        ->assertSeeIn('@welcome-plan-terms', 'Cancel anytime')
        ->assertSeeIn('@plan-price-extra-channels-channels', '+3/month per extra channel')
        ->assertDontSee('7 days')
        ->assertNoJavaScriptErrors();

    expect(trim((string) $page->text('@plan-price-channels')))->toBe('$19')
        ->and(trim((string) $page->text('@welcome-plan-terms')))->toBe('Cancel anytime');
});

test('the plan step does not list the workspace limit, so team members close the list', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@plan-feature-list-channels');
    waitForWebFonts($page);

    expect(welcomePlanLastFeatureLabelTestId($page, 'plan-feature-list-channels'))->toBe('plan-feature-label-channels-team');

    $page->assertMissing('@plan-highlight-channels')
        ->assertMissing('@plan-workspaces-info-channels')
        ->assertNoJavaScriptErrors();
});

test('the review quotes rotate on their own', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-review-paulo_dantas');
    waitForWebFonts($page);

    expect(welcomePlanVisibleReview($page))->toBe('welcome-plan-review-paulo_dantas')
        ->and(waitForWelcomePlanReviewOtherThan($page, 'welcome-plan-review-paulo_dantas'))->toBe('welcome-plan-review-diego');
});

test('clicking a reviewer photo shows their quote', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-reviewer-pedro');
    waitForWebFonts($page);

    $page->click('@welcome-plan-reviewer-pedro');
    waitFor($page, '@welcome-plan-review-pedro');
    waitForWebFonts($page);

    $page->assertVisible('@welcome-plan-review-pedro')
        ->assertAttribute('@welcome-plan-reviewer-pedro', 'aria-pressed', 'true')
        ->assertNoJavaScriptErrors();

    expect(welcomePlanVisibleReviewAfter($page, 7000))->toBe('welcome-plan-review-pedro')
        ->and(waitForWelcomePlanReviewerOpacities($page))->toBe(['active' => [1], 'inactive' => [0.5]]);
});

test('the plan step fits a phone without scrolling and hides the quotes there', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'))->resize(390, 844);
    waitFor($page, '@plan-card-channels');
    waitForWebFonts($page);

    expect(welcomePlanPhoneLayout($page))->toBe(['scrolls' => false, 'quoteVisible' => false]);

    $page->assertVisible('@welcome-plan-continue')
        ->assertNoJavaScriptErrors();
});

test('the feature info opens on a tap or click', function (int $width, int $height): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'))->resize($width, $height);
    waitFor($page, '@plan-feature-info-channels-team');
    waitForWebFonts($page);

    $page->click('@plan-feature-info-channels-team');
    waitFor($page, '@plan-feature-info-channels-team');
    waitForWebFonts($page);

    waitFor($page, '[data-slot="popover-content"]');

    expect(trim((string) $page->text('[data-slot="popover-content"]')))->toStartWith('Invite as many people as you want');

    $page->click('@plan-networks-info-channels');
    waitFor($page, '@plan-networks-channels');
    waitForWebFonts($page);

    $page->assertVisible('@plan-networks-channels')
        ->assertNoJavaScriptErrors();
})->with([
    'desktop' => [1440, 900],
    'phone' => [390, 844],
]);

test('the feature info opens from the keyboard and closes with Escape', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'))->resize(1440, 900);
    waitFor($page, '@plan-feature-info-channels-team');
    waitForWebFonts($page);

    welcomePlanFocus($page, 'plan-feature-info-channels-team');
    $page->keys('@plan-feature-info-channels-team', 'Enter');

    waitFor($page, '[data-slot="popover-content"]');
    $page->assertVisible('[data-slot="popover-content"]');

    $page->keys('@plan-feature-info-channels-team', 'Escape');
    waitForGone($page, '[data-slot="popover-content"]');

    $page->assertMissing('[data-slot="popover-content"]');

    $page->assertNoJavaScriptErrors();
});

test('the activate button shows a spinner while checkout opens', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(welcomeOwnerOnPlanStep());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-continue');
    waitForWebFonts($page);

    welcomePlanStallRequests($page);
    $page->click('@welcome-plan-continue');

    expect(waitForWelcomePlanButtonSpinner($page, 'welcome-plan-continue'))->toBe(['spinner' => true, 'disabled' => true]);
});

test('the plan step shows an offer\'s banner and price', function (string $offer, string $name, string $headline, string $price, ?string $unit, string $period): void {
    config(['trypost.self_hosted' => false]);

    $user = welcomeOwnerOnPlanStep();
    $user->account->offers()->attach(Offer::factory()->{$offer}()->withBanner()->create(), ['claimed_at' => now()]);
    $this->actingAs($user);

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-offer');

    $page->assertSeeIn('@welcome-plan-offer-name', $name)
        ->assertSeeIn('@welcome-plan-offer-headline', $headline)
        ->assertSeeIn('@plan-price-original-channels', '$19/month')
        ->assertSeeIn('@plan-price-channels', $price)
        ->assertSeeIn('@plan-price-suffix-channels', $period)
        ->assertSeeIn('@welcome-plan-continue', 'Activate my account')
        ->assertSeeIn('@welcome-plan-terms', 'Cancel anytime')
        ->assertNoJavaScriptErrors();

    if ($unit === null) {
        $page->assertMissing('@plan-price-unit-channels');
    } else {
        $page->assertSeeIn('@plan-price-unit-channels', $unit);
    }
})->with([
    'black friday shows its unit' => ['blackFriday', 'Black Friday', '50% off your first 3 months', '$9.50', '/month', 'for your first 3 months'],
    'first month has no unit' => ['firstMonth', 'First month', 'Your first month for $1', '$1', null, 'for your first month'],
]);

test('the plan step keeps an offer\'s price but hides its banner when the offer does not show one', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = welcomeOwnerOnPlanStep();
    $user->account->offers()->attach(Offer::factory()->blackFriday()->create(['show_banner' => false]), ['claimed_at' => now()]);
    $this->actingAs($user);

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@plan-price-channels');

    $page->assertMissing('@welcome-plan-offer')
        ->assertSeeIn('@plan-price-channels', '$9.50')
        ->assertNoJavaScriptErrors();
});

test('the plan step shows neither a banner nor an offer price for an offer without copy', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = welcomeOwnerOnPlanStep();
    $user->account->offers()->attach(Offer::factory()->create(), ['claimed_at' => now()]);
    $this->actingAs($user);

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@plan-price-channels');

    $page->assertMissing('@welcome-plan-offer')
        ->assertSeeIn('@plan-price-unit-channels', '/month')
        ->assertMissing('@plan-price-original-channels')
        ->assertDontSee('offers.')
        ->assertNoJavaScriptErrors();

    expect(trim((string) $page->text('@plan-price-channels')))->toBe('$19');
});

test('a trial without a card says so under the button', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = welcomeOwnerOnPlanStep();
    $user->account->offers()->attach(Offer::factory()->freeTrial()->withoutCard()->create(['slug' => 'ft7dnc']), ['claimed_at' => now()]);
    $this->actingAs($user);

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-terms');

    $page->assertSeeIn('@plan-price-channels', 'Free')
        ->assertSeeIn('@welcome-plan-continue', 'Start free trial')
        ->assertSeeIn('@welcome-plan-terms', 'No credit card required')
        ->assertDontSee('Cancel anytime')
        ->assertDontSee('Then $19/month')
        ->assertNoJavaScriptErrors();
});

test('the plan step prices the extra channels in the language the owner reads', function (): void {
    config(['trypost.self_hosted' => false]);
    $owner = welcomeOwnerOnPlanStep();
    $owner->update(['locale' => Locale::PortugueseBrazil]);

    $this->actingAs($owner->fresh());

    $page = visit(route('app.welcome.plan'));
    waitFor($page, '@welcome-plan-continue');

    $page->assertSeeIn('@plan-price-channels', 'R$ 95')
        ->assertSeeIn('@plan-price-suffix-channels', 'até 5 canais')
        ->assertSeeIn('@plan-price-extra-channels-channels', '+15/mês por canal extra')
        ->assertSeeIn('@welcome-plan-terms', 'Cancele quando quiser')
        ->assertNoJavaScriptErrors();
});
