<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Workspace\CreateWorkspace;
use App\Actions\Workspace\DeleteWorkspace;
use App\Http\Requests\App\Workspace\StoreWorkspaceRequest;
use App\Http\Requests\App\Workspace\UpdateWorkspaceRequest;
use App\Jobs\PostHog\TrackWorkspaceLimitHit;
use App\Models\Account;
use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PostHogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $workspaces = $user->accountWorkspaces()
            ->with('media')
            ->withCount(['socialAccounts', 'posts'])
            ->latest()
            ->get();

        return Inertia::render('app/workspaces/Index', [
            'workspaces' => $workspaces,
            'currentWorkspaceId' => $user->current_workspace_id,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $this->authorize('create', Workspace::class);

        $user = $request->user();

        if ($redirect = $this->denyAdditionalWorkspace($user)) {
            return $redirect;
        }

        if ($user->atWorkspaceLimit() && $user->currentWorkspace) {
            rescue(function () use ($user): void {
                TrackWorkspaceLimitHit::dispatchIf(PostHogService::isEnabled(), (string) $user->id, $user->account?->plan?->slug->value, $user->account?->workspaceLimit(), now());
            });

            return redirect()->route('app.workspaces.index')
                ->with('flash.error', __('workspaces.limit_reached'));
        }

        return Inertia::render('app/workspaces/Create', [
            'creationRequestId' => Str::uuid()->toString(),
        ]);
    }

    private function denyAdditionalWorkspace(User $user): ?RedirectResponse
    {
        // Invitee signup shells must stay empty until accept — otherwise they become billable.
        if (Invite::query()->forEmail($user->email)->pending()->exists()) {
            abort(403);
        }

        if (! $user->workspaceLimitApplies()) {
            return null;
        }

        if (! $user->account?->hasActiveSubscription()) {
            return redirect()->route('app.billing.index')
                ->with('flash.error', __('workspaces.subscription_required'));
        }

        return null;
    }

    public function store(StoreWorkspaceRequest $request): RedirectResponse
    {
        $user = $request->user();

        $limitReached = false;
        $data = $request->validated();

        $redirect = DB::transaction(function () use ($user, $data, &$limitReached): ?RedirectResponse {
            Account::query()->whereKey($user->account_id)->lockForUpdate()->first();

            if ($redirect = $this->denyAdditionalWorkspace($user)) {
                return $redirect;
            }

            $creationRequestId = $data['creation_request_id'] ?? null;

            if ($creationRequestId !== null && Workspace::query()
                ->where('account_id', $user->account_id)
                ->where('user_id', $user->id)
                ->where('creation_request_id', $creationRequestId)
                ->exists()) {
                return null;
            }

            if ($user->atWorkspaceLimit()) {
                $limitReached = true;

                return redirect()->route('app.workspaces.index')
                    ->with('flash.error', __('workspaces.limit_reached'));
            }

            CreateWorkspace::execute($user, $data);

            return null;
        });

        if ($redirect) {
            rescue(function () use ($user, $limitReached): void {
                TrackWorkspaceLimitHit::dispatchIf(PostHogService::isEnabled() && $limitReached, (string) $user->id, $user->account?->plan?->slug->value, $user->account?->workspaceLimit(), now());
            });

            return $redirect;
        }

        return redirect()->route('app.posts.index')
            ->with('success', __('workspaces.create.success'));
    }

    public function switch(Request $request, Workspace $workspace): RedirectResponse
    {
        $user = $request->user();

        $this->authorize('view', $workspace);

        if (! $user->belongsToWorkspace($workspace)) {
            abort(403);
        }

        $user->switchWorkspace($workspace);

        return redirect()->route('app.calendar');
    }

    public function settings(Request $request): Response
    {
        $user = $request->user();
        $workspace = $user->currentWorkspace;

        $this->authorize('update', $workspace);

        return Inertia::render('app/settings/workspace/Workspace', [
            'workspace' => $workspace,
            'isOnlyWorkspace' => ! config('trypost.self_hosted')
                && $workspace->account->workspaces()->count() <= 1,
            'otherMemberCount' => $workspace->members()
                ->where('users.id', '!=', $user->id)
                ->whereDoesntHave(
                    'workspaces',
                    fn ($query) => $query
                        ->where('workspaces.account_id', $workspace->account_id)
                        ->where('workspaces.id', '!=', $workspace->id),
                )
                ->count(),
        ]);
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('update', $workspace);

        $request->validate([
            'photo' => ['required', 'image', 'max:2048'],
        ]);

        $workspace->clearMediaCollection('logo');
        $workspace->addMedia($request->file('photo'), 'logo');
        $workspace->unsetRelation('media');

        return back()->with('flash.success', __('settings.flash.logo_updated'));
    }

    public function deleteLogo(Request $request): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('update', $workspace);

        $workspace->clearMediaCollection('logo');
        $workspace->unsetRelation('media');

        return back()->with('flash.success', __('settings.flash.logo_deleted'));
    }

    public function updateSettings(UpdateWorkspaceRequest $request): RedirectResponse
    {
        $user = $request->user();
        $workspace = $user->currentWorkspace;

        $this->authorize('update', $workspace);

        $workspace->update($request->validated());

        return back()->with('flash.success', __('settings.flash.workspace_updated'));
    }

    public function destroy(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('delete', $workspace);

        if (! DeleteWorkspace::execute($workspace)) {
            return back()->with('flash.error', __('workspaces.cannot_delete_last'));
        }

        $request->user()->refresh();

        // No current left (self-hosted last delete / no fallback) — go to create
        // so EnsureHasWorkspace cannot bounce and drop the flash.
        if (! $request->user()->current_workspace_id) {
            return redirect()->route('app.workspaces.create')
                ->with('flash.success', __('workspaces.flash.deleted'));
        }

        // Fallback workspace already set — back into the app, not the picker.
        return redirect()->route('app.calendar')
            ->with('flash.success', __('workspaces.flash.deleted'));
    }
}
