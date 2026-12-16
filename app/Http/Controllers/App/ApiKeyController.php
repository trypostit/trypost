<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\ApiKey\CreateApiKey;
use App\Actions\ApiKey\RegenerateApiKey;
use App\Enums\AccessToken\ExpiryStatus;
use App\Http\Requests\App\ApiKey\StoreApiKeyRequest;
use App\Models\AccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageTeam', $workspace);

        $tokens = AccessToken::where('user_id', $request->user()->id)
            ->where('workspace_id', $workspace->id)
            ->where('revoked', false)
            ->personalAccessApiKey()
            ->latest()
            ->get()
            ->map(fn (AccessToken $token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at,
                'expires_at' => $token->expires_at,
                'created_at' => $token->created_at,
                'status' => ExpiryStatus::for($token->expires_at)->value,
            ]);

        return Inertia::render('app/settings/workspace/ApiKeys', [
            'workspace' => $workspace,
            'apiTokens' => $tokens,
        ]);
    }

    public function store(StoreApiKeyRequest $request): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageTeam', $workspace);

        $created = CreateApiKey::execute(
            $request->user(),
            $workspace,
            $request->validated(),
        );

        return Inertia::flash('plainToken', $created['plain_token'])->back();
    }

    public function regenerate(Request $request, string $tokenId): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageTeam', $workspace);

        $regenerated = RegenerateApiKey::execute(
            $request->user(),
            $workspace,
            $this->findToken($request, $workspace->id, $tokenId),
        );

        return Inertia::flash('plainToken', $regenerated['plain_token'])->back();
    }

    public function destroy(Request $request, string $tokenId): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageTeam', $workspace);

        $this->findToken($request, $workspace->id, $tokenId)
            ->forceFill(['revoked' => true])
            ->saveQuietly();

        return back()->with('flash.success', __('settings.api_keys.flash.deleted'));
    }

    private function findToken(Request $request, string $workspaceId, string $tokenId): AccessToken
    {
        $token = AccessToken::where('id', $tokenId)
            ->where('user_id', $request->user()->id)
            ->where('workspace_id', $workspaceId)
            ->where('revoked', false)
            ->personalAccessApiKey()
            ->first();

        if (! $token) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $token;
    }
}
