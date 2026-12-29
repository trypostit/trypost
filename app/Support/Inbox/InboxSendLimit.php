<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Keyed by account, so every member and token, on the web, the API and MCP,
 * spends the same budget.
 */
final class InboxSendLimit
{
    private const int DECAY_SECONDS = 60;

    public static function hit(SocialAccount $account, string $field): void
    {
        $key = "inbox-send:account:{$account->workspace->account_id}";

        if (RateLimiter::tooManyAttempts($key, config()->integer('trypost.inbox.sends_per_account_per_minute'))) {
            throw ValidationException::withMessages([$field => __('inbox.errors.too_many_sends', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);
    }
}
