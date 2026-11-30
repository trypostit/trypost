<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\ShareLink\CreateShareLink;
use App\Actions\ShareLink\ListShareLinks;
use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\ShareLink\Source;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShareLink\StoreShareLinkRequest;
use App\Http\Resources\App\ShareLinkResource;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ShareLinkController extends Controller
{
    public function index(Request $request): Response
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageAccounts', $workspace);

        return Inertia::render('app/settings/workspace/ShareLinks', [
            'hasData' => fn (): bool => $workspace->shareLinks()->exists(),
            'shareLinks' => Inertia::scroll(fn () => ShareLinkResource::collection(
                ListShareLinks::execute($workspace)->paginate((int) config('app.pagination.default')),
            ))->matchOn('data.id'),
        ]);
    }

    public function store(StoreShareLinkRequest $request): JsonResponse
    {
        $link = CreateShareLink::execute($request->user()->currentWorkspace, $request->user(), Source::Web, $request->validated());

        return ShareLinkResource::make($link->load(['creator:id,name', 'socialAccounts']))
            ->response()
            ->setStatusCode(SymfonyResponse::HTTP_CREATED);
    }

    public function destroy(Request $request, ShareLink $shareLink): RedirectResponse
    {
        $this->authorizeLink($request, $shareLink);

        RevokeShareLink::execute($shareLink);

        return back();
    }

    private function authorizeLink(Request $request, ShareLink $shareLink): void
    {
        $workspace = $request->user()->currentWorkspace;

        abort_unless($shareLink->workspace_id === $workspace->id, SymfonyResponse::HTTP_NOT_FOUND);

        $this->authorize('manageAccounts', $workspace);
    }
}
