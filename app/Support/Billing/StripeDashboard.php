<?php

declare(strict_types=1);

namespace App\Support\Billing;

use Illuminate\Support\Str;

final class StripeDashboard
{
    private const string URL = 'https://dashboard.stripe.com';

    public static function customerUrl(?string $stripeId): ?string
    {
        if (blank($stripeId)) {
            return null;
        }

        if (Str::startsWith((string) config('cashier.secret'), 'sk_test_')) {
            return self::URL."/test/customers/{$stripeId}";
        }

        return self::URL."/customers/{$stripeId}";
    }
}
