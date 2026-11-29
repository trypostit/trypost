<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\User\ListUsersForAdmin;
use App\Actions\User\Profile\BuildUserActivity;
use App\Actions\User\Profile\BuildUserBilling;
use App\Actions\User\Profile\BuildUserIntegrations;
use App\Actions\User\Profile\BuildUserOverview;
use App\Actions\User\Profile\BuildUserPosts;
use App\Actions\User\Profile\BuildUserWorkspaces;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\User\IndexUserRequest;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(IndexUserRequest $request): Response
    {
        return Inertia::render('admin/users/Index', [
            'users' => Inertia::scroll(fn () => AdminUserResource::collection(
                ListUsersForAdmin::execute($request->search(), $request->status() === 'blocked')->paginate((int) config('app.pagination.default')),
            )),
            'filters' => [
                'search' => (string) $request->search(),
                'status' => $request->status(),
            ],
        ]);
    }

    public function show(User $user): Response
    {
        return Inertia::render('admin/users/Show', [
            'user' => fn (): AdminUserResource => AdminUserResource::make($user->loadMissing(['account.plan', 'account.subscriptions'])->loadCount('workspaces')),
            'overview' => fn (): array => BuildUserOverview::execute($user),
            'workspaces' => Inertia::optional(fn (): array => BuildUserWorkspaces::execute($user)),
            'posts' => Inertia::optional(fn (): array => BuildUserPosts::execute($user)),
            'integrations' => Inertia::optional(fn (): array => BuildUserIntegrations::execute($user)),
            'billing' => Inertia::optional(fn (): array => BuildUserBilling::execute($user)),
            'activity' => Inertia::optional(fn (): array => BuildUserActivity::execute($user)),
        ]);
    }
}
