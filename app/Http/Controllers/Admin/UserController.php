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
use App\Enums\Admin\UserProfileTab;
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
        $tab = $request->enum('tab', UserProfileTab::class) ?? UserProfileTab::Overview;

        return Inertia::render('admin/users/Show', [
            'tab' => $tab->value,
            'user' => fn (): UserResource => UserResource::make($user->loadMissing(['account.plan', 'account.subscriptions'])),
            'overview' => fn (): array => BuildOverview::execute($user),
            'workspaces' => $this->tabData($tab, UserProfileTab::Workspaces, fn (): array => BuildWorkspaces::execute($user)),
            'posts' => $this->tabData($tab, UserProfileTab::Posts, fn (): array => BuildPosts::execute($user)),
            'integrations' => $this->tabData($tab, UserProfileTab::Integrations, fn (): array => BuildIntegrations::execute($user)),
            'billing' => $this->tabData($tab, UserProfileTab::Billing, fn (): array => BuildBilling::execute($user)),
            'activity' => $this->tabData($tab, UserProfileTab::Activity, fn (): array => BuildActivity::execute($user)),
        ]);
    }

    /**
     * The open tab's data loads right after the page; another tab's only when it is opened.
     *
     * @param  Closure(): array<string, mixed>  $build
     */
    private function tabData(UserProfileTab $open, UserProfileTab $tab, Closure $build): DeferProp|OptionalProp
    {
        if ($open === $tab) {
            return Inertia::defer($build);
        }

        return Inertia::optional($build);
    }
}
