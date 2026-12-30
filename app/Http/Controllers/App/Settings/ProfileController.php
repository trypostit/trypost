<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Settings;

use App\Actions\Auth\ListActiveSessions;
use App\Actions\Auth\ListConnectedAccounts;
use App\Actions\User\DeleteUser;
use App\Actions\Wallet\ShowBalanceLostWithAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Settings\ProfileDeleteRequest;
use App\Http\Requests\App\Settings\ProfileUpdateRequest;
use App\Http\Requests\App\Settings\UpdateLanguageRequest;
use App\Http\Requests\App\Settings\UploadPhotoRequest;
use App\Jobs\PostHog\SyncUser;
use App\Services\PostHogService;
use App\Support\Auth\PasswordRequirements;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('app/settings/profile/Profile', [
            'tab' => $request->string('tab')->toString(),
            'hasAppAccess' => $user->account?->hasAppAccess() === true,
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'hasPassword' => (bool) $user->password,
            'passwordRequirements' => PasswordRequirements::checklist(),
            'connectedAccounts' => ListConnectedAccounts::execute($user),
            'balanceLostWithAccount' => ShowBalanceLostWithAccount::execute($user),
            'sessions' => ListActiveSessions::execute($user, $request->session()->getId()),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        session()->flash('flash.banner', __('settings.flash.profile_updated'));
        session()->flash('flash.bannerStyle', 'success');

        return to_route('app.profile.edit');
    }

    public function uploadPhoto(UploadPhotoRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->clearMediaCollection('avatar');
        $user->addMedia($request->file('photo'), 'avatar');
        $user->unsetRelation('media');

        session()->flash('flash.banner', __('settings.flash.photo_updated'));
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }

    public function deletePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->clearMediaCollection('avatar');
        $user->unsetRelation('media');

        session()->flash('flash.banner', __('settings.flash.photo_deleted'));
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }

    public function updateLanguage(UpdateLanguageRequest $request): RedirectResponse
    {
        $request->user()->update(['locale' => $request->validated('locale')]);

        if (PostHogService::shouldTrack()) {
            SyncUser::dispatch((string) $request->user()->id);
        }

        return back();
    }

    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        if (! DeleteUser::execute($request->user(), $request)) {
            session()->flash('flash.banner', __('settings.flash.delete_failed_billing'));
            session()->flash('flash.bannerStyle', 'danger');

            return to_route('app.profile.edit');
        }

        return redirect()->route('login');
    }
}
