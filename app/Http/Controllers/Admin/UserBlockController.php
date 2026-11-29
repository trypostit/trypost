<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\User\BlockUser;
use App\Actions\User\UnblockUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\User\BlockUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserBlockController extends Controller
{
    public function store(BlockUserRequest $request, User $user, BlockUser $blockUser): RedirectResponse
    {
        $blockUser->execute($request->user(), $user, $request->reason());

        return back();
    }

    public function destroy(Request $request, User $user, UnblockUser $unblockUser): RedirectResponse
    {
        Gate::authorize('unblock', User::class);

        $unblockUser->execute($request->user(), $user);

        return back();
    }
}
