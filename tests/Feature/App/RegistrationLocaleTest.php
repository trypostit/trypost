<?php

declare(strict_types=1);

use App\Enums\User\Locale;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(fn () => config()->set('trypost.self_hosted', false));

/**
 * @param  array<string, string>  $overrides
 */
function registerWithLocale(array $overrides = []): TestResponse
{
    return test()->post(route('register.store'), array_merge([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => strongPassword(),
        'locale' => 'en',
    ], $overrides));
}

test('the register screen starts the switcher on the default locale', function (): void {
    $this->get(route('register'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('app/auth/Register')
            ->where('locale', Locale::DEFAULT->value)
        );
});

test('registering stores the picked locale on the user', function (): void {
    registerWithLocale(['locale' => 'pt-BR'])->assertSessionHasNoErrors();

    expect(User::where('email', 'test@example.com')->first()->locale)
        ->toBe(Locale::PortugueseBrazil);
});

test('the locale is required, since the register form always submits one', function (): void {
    registerWithLocale(['locale' => null])->assertSessionHasErrors('locale');

    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});

test('an unsupported locale is rejected rather than stored', function (): void {
    registerWithLocale(['locale' => 'fi'])->assertSessionHasErrors('locale');

    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});

test('social registration always stores the default locale', function (string $provider, string $driver): void {
    config([
        'trypost.google_auth_enabled' => true,
        'trypost.github_auth_enabled' => true,
    ]);

    $socialiteUser = new SocialiteUser;
    $socialiteUser->id = "{$provider}-locale";
    $socialiteUser->name = 'Social User';
    $socialiteUser->email = "{$provider}-locale@example.com";

    Socialite::shouldReceive('driver')
        ->with($driver)
        ->andReturn($mock = Mockery::mock());

    $mock->shouldReceive('user')->andReturn($socialiteUser);

    $this->get(route("auth.{$provider}.callback"));

    expect(User::where('email', "{$provider}-locale@example.com")->first()->locale)
        ->toBe(Locale::DEFAULT);
})->with([
    ['google', 'google-auth'],
    ['github', 'github'],
]);
