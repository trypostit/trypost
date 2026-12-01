<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\User\StartImpersonation;
use App\Actions\User\StopImpersonation;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ImpersonationController extends Controller
{
    public function store(Request $request, User $user, StartImpersonation $startImpersonation): Response
    {
        Gate::authorize('impersonate', $user);

        $startImpersonation->execute($request, $request->user(), $user);

        return Inertia::location(route('app.calendar'));
    }

    public function destroy(Request $request, StopImpersonation $stopImpersonation): Response
    {
        abort_unless(Impersonation::isActive(), Response::HTTP_NOT_FOUND);

        $impersonated = $request->user();
        $admin = $stopImpersonation->execute($request, $impersonated);

        if (blank($admin)) {
            return Inertia::location(route('login'));
        }

        if ($admin->canAccessAdmin()) {
            return Inertia::location(route('admin.users.show', $impersonated));
        }

        return Inertia::location(route('app.calendar'));
    }
}
