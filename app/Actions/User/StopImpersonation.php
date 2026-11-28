<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StopImpersonation
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    /**
     * Works even if the admin left `ADMIN_EMAILS` meanwhile; when the admin's
     * account is gone, the session ends so nobody stays signed in as the customer.
     */
    public function execute(Request $request, User $impersonated): ?User
    {
        $admin = User::query()->find(Impersonation::impersonatorId());

        $request->session()->forget(Impersonation::SESSION_KEY);

        if (! $admin instanceof User) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return null;
        }

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        $this->recordAdminAction->execute($admin, AdminActionType::StopImpersonation, $impersonated);

        return $admin;
    }
}
