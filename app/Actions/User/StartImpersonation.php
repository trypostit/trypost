<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class StartImpersonation
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    public function execute(Request $request, User $admin, User $user): void
    {
        $this->recordAdminAction->execute($admin, AdminActionType::StartImpersonation, $user);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(Impersonation::SESSION_KEY, $admin->id);
        Inertia::clearHistory();
    }
}
