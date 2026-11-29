<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\User\StartImpersonation;
use App\Http\Controllers\Controller;
use App\Models\User;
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
}
