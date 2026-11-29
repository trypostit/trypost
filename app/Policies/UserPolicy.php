<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function impersonate(User $admin, User $target): Response
    {
        if (! $admin->canAccessAdmin()) {
            return Response::deny();
        }

        if ($target->canAccessAdmin()) {
            return Response::deny('You cannot view the app as an admin.');
        }

        return Response::allow();
    }

    public function block(User $admin, User $target): Response
    {
        if (! $admin->canAccessAdmin()) {
            return Response::deny();
        }

        if ($target->canAccessAdmin()) {
            return Response::deny('An admin cannot be blocked.');
        }

        return Response::allow();
    }

    public function unblock(User $admin): bool
    {
        return $admin->canAccessAdmin();
    }
}
