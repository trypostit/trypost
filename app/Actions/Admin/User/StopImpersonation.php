<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Actions\Admin\RecordAction;
use App\Actions\Auth\LogoutAndInvalidateSession;
use App\Enums\Admin\ActionType;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class StopImpersonation
{
    public function __construct(private readonly RecordAction $recordAction) {}

    /**
     * Works even if the admin left `ADMIN_EMAILS` meanwhile; when the admin's
     * account is gone, the session ends so nobody stays signed in as the customer.
     */
    public function execute(Request $request, User $impersonated): ?User
    {
        $admin = User::query()->find(Impersonation::impersonatorId());

        if (blank($admin)) {
            LogoutAndInvalidateSession::execute($request);

            return null;
        }

        $request->session()->invalidate();
        Auth::guard('web')->login($admin);
        Inertia::clearHistory();

        $this->recordAction->execute($admin, ActionType::StopImpersonation, $impersonated);

        return $admin;
    }
}
