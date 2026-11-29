<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Auth;

use App\Enums\User\Locale;
use App\Http\Middleware\App\LogoutBlockedUser;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule as ValidationRule;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'locale' => ['nullable', ValidationRule::enum(Locale::class)],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials and redirect a blocked user.
     *
     * @throws ValidationException
     */
    public function authenticate(): ?RedirectResponse
    {
        $this->ensureIsNotRateLimited();

        $blockedRedirect = null;
        $authenticated = Auth::attemptWhen(
            $this->only('email', 'password'),
            function (User $user) use (&$blockedRedirect): bool {
                $blockedRedirect = LogoutBlockedUser::redirectIfBlocked($user);

                return $blockedRedirect === null;
            },
            $this->boolean('remember'),
        );

        if (! $authenticated && $blockedRedirect === null) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $blockedRedirect;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
