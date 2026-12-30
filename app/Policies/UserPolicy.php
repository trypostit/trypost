<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\Admin\Impersonation;

class UserPolicy
{
    public function delete(User $user, User $target): bool
    {
        if (Impersonation::isActive()) {
            return false;
        }

        return $user->is($target);
    }
}
