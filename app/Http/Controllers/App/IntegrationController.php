<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\AccessToken\ListConnectedMcpClients;
use App\Enums\AccessToken\McpClient;
use App\Enums\Integration\Integration;
use App\Http\Middleware\App\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class IntegrationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('view', $request->user()->currentWorkspace);

        return Inertia::render('app/settings/workspace/integrations/Index', [
            'integrations' => Integration::available(),
        ]);
    }

    public function show(Request $request, Integration $integration): Response
    {
        $user = $request->user();

        $this->authorize('view', $user->currentWorkspace);

        abort_unless($integration->isAvailable(), HttpResponse::HTTP_NOT_FOUND);

        $connected = $this->isConnected($user, $integration->mcpClient());

        if ($connected === true) {
            Cache::forget(HandleInertiaRequests::mcpPromptCacheKey($user, $user->currentWorkspace));
        }

        return Inertia::render('app/settings/workspace/integrations/Show', [
            'integration' => $integration,
            'mcpUrl' => route('mcp.trypost'),
            'baseUrl' => Str::rtrim(config('app.url'), '/'),
            'connected' => $connected,
        ]);
    }

    private function isConnected(User $user, ?McpClient $client): ?bool
    {
        if ($client === null) {
            return null;
        }

        return collect(ListConnectedMcpClients::forUser($user, $user->currentWorkspace))
            ->contains(fn (array $connected): bool => McpClient::fromClientName(data_get($connected, 'name')) === $client);
    }
}
