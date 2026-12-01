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
use Closure;
use Illuminate\Http\Request;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\OptionalProp;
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

    public function show(Request $request, User $user): Response
    {
        $open = $request->string('tab')->toString();

        $tabs = collect([
            'workspaces' => fn (): array => BuildWorkspaces::execute($user),
            'posts' => fn (): array => BuildPosts::execute($user),
            'integrations' => fn (): array => BuildIntegrations::execute($user),
            'billing' => fn (): array => BuildBilling::execute($user),
            'activity' => fn (): array => BuildActivity::execute($user),
        ]);

        return Inertia::render('admin/users/Show', [
            'tab' => $open,
            'user' => fn (): UserResource => UserResource::make($user->loadMissing(['account.plan', 'account.subscriptions'])),
            'overview' => fn (): array => BuildOverview::execute($user),
            ...$tabs->map(fn (Closure $build, string $tab): DeferProp|OptionalProp => $this->tabData($open, $tab, $build))->all(),
        ]);
    }

    /**
     * The open tab's data loads right after the page; another tab's only when it is opened.
     *
     * @param  Closure(): array<string, mixed>  $build
     */
    private function tabData(string $open, string $tab, Closure $build): DeferProp|OptionalProp
    {
        if ($open === $tab) {
            return Inertia::defer($build);
        }

        return Inertia::optional($build);
    }
}
