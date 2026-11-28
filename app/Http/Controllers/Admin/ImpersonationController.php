<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\User\StartImpersonation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\User\ImpersonateUserRequest;
use App\Models\User;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ImpersonationController extends Controller
{
    public function store(ImpersonateUserRequest $request, User $user, StartImpersonation $startImpersonation): Response
    {
        $startImpersonation->execute($request, $request->user(), $user);

        return Inertia::location(route('app.calendar'));
    }
}
