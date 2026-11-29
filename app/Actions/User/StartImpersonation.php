<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class StartImpersonation
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    public function execute(Request $request, User $admin, User $user): void
    {
        if ($user->isBlocked()) {
            throw ValidationException::withMessages([
                'user' => 'Unblock this user before viewing the app as them.',
            ]);
        }

        $this->recordAdminAction->execute($admin, AdminActionType::StartImpersonation, $user);

        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->put(Impersonation::SESSION_KEY, $admin->id);
        Inertia::clearHistory();
    }
}
