<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Actions\Auth\LogoutAndInvalidateSession;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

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

        if (blank($admin)) {
            LogoutAndInvalidateSession::execute($request);
            Inertia::clearHistory();

            return null;
        }

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        Inertia::clearHistory();

        $this->recordAdminAction->execute($admin, AdminActionType::StopImpersonation, $impersonated);

        return $admin;
    }
}
