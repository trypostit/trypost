<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Support\ChannelPermissions;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Connects LinkedIn company pages through a LinkedIn app of their own
 * (`LINKEDIN_PAGE_CLIENT_ID`), for installs whose Community Management app
 * cannot also carry "Sign In with LinkedIn using OpenID Connect". The member
 * logs in with the organization scopes only and is offered the pages they
 * administer; the personal profile connects through `LinkedInController`.
 * Without a page app of its own this flow hands over to the LinkedIn one.
 */
class LinkedInPageController extends LinkedInController
{
    protected string $driver = 'linkedin-page';

    protected SocialPlatform $platform = SocialPlatform::LinkedInPage;

    protected function ensurePlatformEnabled(): void
    {
        if (! $this->platform->isEnabled()) {
            abort(Response::HTTP_FORBIDDEN, 'This platform is currently unavailable.');
        }
    }

    public function connect(Request $request): Response
    {
        if (! $this->platform->hasOwnApp()) {
            return redirect()->route('app.social.linkedin.connect', $request->query());
        }

        return parent::connect($request);
    }

    public function callback(Request $request): RedirectResponse
    {
        $workspace = $this->connectWorkspace($request);

        try {
            $member = Socialite::driver($this->driver)->user();
            $scopes = $this->reportedScopes($member->approvedScopes);

            if (filled(ChannelPermissions::missingFrom($scopes, $this->platform, GatedFeature::Publish))) {
                return $this->redirectForMissingPublishPermission($scopes);
            }

            $credentials = [
                'access_token' => $member->token,
                'refresh_token' => $member->refreshToken,
                'token_expires_at' => $member->expiresIn ? now()->addSeconds($member->expiresIn) : null,
                'scopes' => $scopes,
            ];

            $identities = collect($this->fetchOrganizations($member->token))
                ->map(fn (array $organization): array => $this->organizationIdentity($organization, $member, $credentials))
                ->all();

            if (blank($identities)) {
                return $this->failConnection('page_not_found');
            }

            return $this->offerIdentities($workspace, $identities, $this->reconnectAccount($workspace), 'page_not_found');
        } catch (Exception $e) {
            Log::error('LinkedIn Page OAuth Error', [
                'error' => $e->getMessage(),
            ]);

            return $this->failConnection('error_connecting');
        }
    }
}
