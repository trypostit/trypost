<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\User\ListUsers;
use App\Actions\Admin\User\Profile\BuildActivity;
use App\Actions\Admin\User\Profile\BuildBilling;
use App\Actions\Admin\User\Profile\BuildIntegrations;
use App\Actions\Admin\User\Profile\BuildOverview;
use App\Actions\Admin\User\Profile\BuildPosts;
use App\Actions\Admin\User\Profile\BuildWorkspaces;
use App\Enums\Admin\UserStatusFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\User\IndexUserRequest;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(IndexUserRequest $request): Response
    {
        return Inertia::render('admin/users/Index', [
            'users' => Inertia::scroll(fn () => UserResource::collection(
                ListUsers::execute($request->status() === UserStatusFilter::Blocked)->paginate((int) config('app.pagination.default')),
            )),
            'filters' => [
                'status' => $request->status()->value,
            ],
        ]);
    }

    public function show(User $user): Response
    {
        return Inertia::render('admin/users/Show', [
            'user' => fn (): UserResource => UserResource::make($user->loadMissing(['account.plan', 'account.subscriptions'])->loadCount('workspaces')),
            'overview' => fn (): array => BuildOverview::execute($user),
            'workspaces' => Inertia::optional(fn (): array => BuildWorkspaces::execute($user)),
            'posts' => Inertia::optional(fn (): array => BuildPosts::execute($user)),
            'integrations' => Inertia::optional(fn (): array => BuildIntegrations::execute($user)),
            'billing' => Inertia::optional(fn (): array => BuildBilling::execute($user)),
            'activity' => Inertia::optional(fn (): array => BuildActivity::execute($user)),
        ]);
    }
}
