<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Actions\Offer\ClaimOffer;
use App\Models\Account;
use App\Models\Offer;
use App\Support\Admin\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureOffer
{
    public const string SESSION_KEY = 'pending_offer';

    /**
     * Claims an `?offer=` for a signed-in owner at once. A guest's slug waits
     * in the session until they sign in as the owner: signup (email, Google,
     * GitHub) and login all land on an authenticated request, so none of them
     * handles it. When that request carries a slug of its own that cannot be
     * claimed, the waiting one is claimed instead, and an owner left without
     * either gets the default offer, never while an admin impersonates them.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->offerSlug($request);
        $user = $request->user();

        if (blank($user)) {
            if (filled($slug) && filled(Offer::findAvailable($slug))) {
                $request->session()->put(self::SESSION_KEY, $slug);
            }
        } elseif ($user->isAccountOwner()) {
            $this->claimForOwner($user->account, $slug, $request->session()->pull(self::SESSION_KEY));
        }

        return $next($request);
    }

    private function claimForOwner(Account $account, ?string $slug, ?string $pendingSlug): void
    {
        if (filled($slug) && filled(ClaimOffer::execute($account, $slug))) {
            return;
        }

        if (filled($pendingSlug) && filled(ClaimOffer::execute($account, $pendingSlug))) {
            return;
        }

        if (Impersonation::isActive()) {
            return;
        }

        ClaimOffer::executeDefault($account);
    }

    /**
     * The `?offer=` slug, or null when it is missing, blank or not a string
     * (`?offer[]=`), which a page must ignore instead of failing on.
     */
    private function offerSlug(Request $request): ?string
    {
        $slug = $request->query('offer');

        return is_string($slug) && filled($slug) ? $slug : null;
    }
}
