<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Session\DatabaseSessionHandler;

/** While an admin impersonates, the session row stays the admin's: the browser is theirs, not the customer's. */
class ImpersonationAwareDatabaseSessionHandler extends DatabaseSessionHandler
{
    protected function userId(): mixed
    {
        return Impersonation::impersonatorId() ?? parent::userId();
    }
}
