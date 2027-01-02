<?php

declare(strict_types=1);

use App\Enums\User\Theme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('the profile tabs keep password, login and sessions apart and remember the open tab in the url', function (bool $selfHosted, string $layout): void {
    config(['trypost.self_hosted' => $selfHosted]);
    $this->actingAs(User::factory()->create());

    $page = visit(route('app.profile.edit'));
    waitFor($page, $layout);
    waitFor($page, '@profile-tab-login');

    $page->assertVisible('@update-profile-button')
        ->assertMissing('@profile-new-password')
        ->click('@profile-tab-login');
    waitFor($page, '@profile-new-password');

    $page->assertVisible('[data-test="connected-account-google"]')
        ->assertQueryStringHas('tab', 'login')
        ->click('@profile-tab-sessions');
    waitFor($page, '@profile-sessions');

    $page->assertQueryStringHas('tab', 'sessions')
        ->assertMissing('@profile-new-password')
        ->assertNoJavaScriptErrors();
})->with([
    'with app access' => [true, '@settings-sidebar'],
    'without app access' => [false, '@welcome-account-menu'],
]);

test('a link to the login tab opens it', function (): void {
    $this->actingAs(User::factory()->create());

    $page = visit(route('app.profile.edit', ['tab' => 'login']));
    waitFor($page, '@profile-new-password');

    $page->assertVisible('@profile-new-password')
        ->assertMissing('@update-profile-button')
        ->assertNoJavaScriptErrors();
});

test('the delete account button sits under a neutral warning', function (): void {
    $this->actingAs(User::factory()->create());

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@delete-account-warning');

    expect($page->script(<<<'JS'
        (() => {
            const warning = document.querySelector('[data-testid="delete-account-warning"]').getBoundingClientRect();
            const button = document.querySelector('[data-testid="delete-account-button"]').getBoundingClientRect();
            const warningColor = getComputedStyle(document.querySelector('[data-testid="delete-account-warning"]')).backgroundColor;
            const buttonColor = getComputedStyle(document.querySelector('[data-testid="delete-account-button"]')).backgroundColor;
            return button.top >= warning.bottom && Math.round(button.left) === Math.round(warning.left) && warningColor !== buttonColor;
        })()
    JS))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('each session shows its browser and system icons under the log out button', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'firefox-on-windows',
        'user_id' => $user->id,
        'ip_address' => '203.0.113.7',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:130.0) Gecko/20100101 Firefox/130.0',
        'payload' => '',
        'last_activity' => now()->subHour()->timestamp,
    ]);
    $this->actingAs($user);

    $page = visit(route('app.profile.edit', ['tab' => 'sessions']));
    waitFor($page, '@session-browser-icon-'.hash('sha256', 'firefox-on-windows'));

    $page->assertAttribute('@session-browser-icon-'.hash('sha256', 'firefox-on-windows'), 'src', '/images/browsers/firefox.svg')
        ->assertAttribute('@session-os-icon-'.hash('sha256', 'firefox-on-windows'), 'src', '/images/os/windows.png')
        ->assertSeeIn('@session-last-activity-'.hash('sha256', 'firefox-on-windows'), 'Last activity an hour ago');

    expect($page->script(<<<'JS'
        (() => {
            const button = document.querySelector('[data-test="log-out-other-sessions-button"]').getBoundingClientRect();
            const firstRow = document.querySelector('[data-test="session-row"]').getBoundingClientRect();
            return button.bottom <= firstRow.top;
        })()
    JS))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('the apple logo of a mac session turns light on the dark theme', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['theme' => Theme::Dark]);
    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'safari-on-mac',
        'user_id' => $user->id,
        'ip_address' => '203.0.113.8',
        'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
        'payload' => '',
        'last_activity' => now()->subHour()->timestamp,
    ]);
    $this->actingAs($user);

    $page = visit(route('app.profile.edit', ['tab' => 'sessions']));
    waitFor($page, '@session-os-icon-'.hash('sha256', 'safari-on-mac'));

    expect($page->script('getComputedStyle(document.querySelector(\'[data-testid="session-os-icon-'.hash('sha256', 'safari-on-mac').'"]\')).filter'))->toBe('invert(1)');
    $page->assertNoJavaScriptErrors();
});

test('the github mark is drawn in the text color on the dark theme while google keeps its colors', function (): void {
    $this->actingAs(User::factory()->create(['theme' => Theme::Dark]));

    $page = visit(route('app.profile.edit', ['tab' => 'login']));
    waitFor($page, '@connected-account-icon-github');

    $github = $page->script(<<<'JS'
        (() => {
            const mark = document.querySelector('[data-testid="connected-account-icon-github"]');

            return { fill: getComputedStyle(mark.querySelector('path')).fill, text: getComputedStyle(mark).color, page: getComputedStyle(document.body).backgroundColor };
        })()
    JS);

    expect($github['fill'])->toBe($github['text'])
        ->and($github['fill'])->not->toBe($github['page'])
        ->and($page->script('[...document.querySelectorAll(\'[data-testid="connected-account-icon-google"] path\')].some((path) => getComputedStyle(path).fill.startsWith("url("))'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('logging out other devices asks for a plain confirmation without a password', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $table = config('session.table', 'sessions');
    DB::table($table)->insert([
        ['id' => 'phone', 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
        ['id' => 'laptop', 'user_id' => $user->id, 'ip_address' => '203.0.113.10', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:130.0) Gecko/20100101 Firefox/130.0', 'payload' => '', 'last_activity' => now()->subMinutes(90)->timestamp],
    ]);
    $this->actingAs($user);

    $page = visit(route('app.profile.edit', ['tab' => 'sessions']));
    waitFor($page, '@session-browser-icon-'.hash('sha256', 'phone'));
    $page->click('[data-test="log-out-other-sessions-button"]');
    waitFor($page, '@confirm-log-out-other-sessions');

    expect($page->script('document.querySelectorAll(\'[data-testid="confirm-delete-modal"] input\').length'))->toBe(0);

    $page->click('@confirm-log-out-other-sessions');
    waitForDatabase($page, fn () => ! DB::table($table)->whereIn('id', ['phone', 'laptop'])->exists());

    expect(DB::table($table)->whereIn('id', ['phone', 'laptop'])->exists())->toBeFalse();
    $page->assertNoJavaScriptErrors();
});
