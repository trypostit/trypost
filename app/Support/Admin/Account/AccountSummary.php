<?php

declare(strict_types=1);

namespace App\Support\Admin\Account;

use App\Models\Account;
use Illuminate\Support\Str;

final class AccountSummary
{
    /** @return array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string} */
    public static function of(string $accountId, ?Account $account): array
    {
        return [
            'account_id' => $accountId,
            'user_id' => $account?->owner?->id,
            'name' => self::displayName($account),
            'email' => $account?->owner?->email,
            'plan' => $account?->plan?->name,
        ];
    }

    /** Some owners sign up with a name like "_", so their email shows instead. */
    private static function displayName(?Account $account): ?string
    {
        $name = (string) $account?->owner?->name;

        if (Str::isMatch('/[\pL\pN]/u', $name)) {
            return $name;
        }

        return $account?->owner?->email;
    }
}
