<?php

declare(strict_types=1);

namespace App\Support\Admin\Account;

use App\Models\Account;

final class AccountSummary
{
    /** @return array{account_id: string, user_id: ?string, name: ?string, email: ?string, plan: ?string} */
    public static function forAccount(string $accountId, ?Account $account): array
    {
        return [
            'account_id' => $accountId,
            'user_id' => $account?->owner?->id,
            'name' => $account?->owner?->name,
            'email' => $account?->owner?->email,
            'plan' => $account?->plan?->name,
        ];
    }
}
