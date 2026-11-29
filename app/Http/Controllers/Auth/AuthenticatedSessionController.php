<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LogoutAndInvalidateSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Auth\LoginRequest;
use App\Jobs\PostHog\SyncUser;
use App\Models\Invite;
use App\Services\PostHogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('app/auth/Login', [
            'status' => session('status'),
            'email' => $request->query('email'),
            'invite' => $request->query('invite'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        if (! $request->authenticate()) {
            return redirect()->route('login.blocked');
        }

        $request->session()->regenerate();

        if ($locale = $request->validated('locale')) {
            $user = $request->user();
            $user->update(['locale' => $locale]);

            if (PostHogService::shouldTrack()) {
                SyncUser::dispatch((string) $user->id);
            }
        }

        if ($invite = Invite::fromId($request->string('invite')->toString())) {
            return redirect()->route('app.invites.show', $invite);
        }

        return redirect()->intended(route('app.calendar'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        LogoutAndInvalidateSession::execute($request);

        return redirect()->route('app.home');
    }
}
