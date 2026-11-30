<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\ShareLink\CreateShareLink;
use App\Actions\ShareLink\ListShareLinks;
use App\Actions\ShareLink\RevokeShareLink;
use App\Enums\ShareLink\Source;
use App\Http\Requests\Api\ShareLink\StoreShareLinkRequest;
use App\Http\Resources\Api\ShareLinkResource;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ShareLinkController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageAccounts', $workspace);

        return ShareLinkResource::collection(ListShareLinks::execute($workspace)->paginate((int) config('app.pagination.default')));
    }

    public function store(StoreShareLinkRequest $request): JsonResponse
    {
        $link = CreateShareLink::execute($request->user()->currentWorkspace, $request->user(), Source::Api, $request->validated());

        return ShareLinkResource::make($link->load('socialAccounts'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, ShareLink $shareLink): ShareLinkResource
    {
        $this->authorizeLink($request, $shareLink);

        return ShareLinkResource::make($shareLink->load('socialAccounts'));
    }

    public function destroy(Request $request, ShareLink $shareLink): ShareLinkResource
    {
        $this->authorizeLink($request, $shareLink);

        return ShareLinkResource::make(RevokeShareLink::execute($shareLink)->load('socialAccounts'));
    }

    private function authorizeLink(Request $request, ShareLink $shareLink): void
    {
        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageAccounts', $workspace);

        abort_unless($shareLink->workspace_id === $workspace->id, Response::HTTP_NOT_FOUND);
    }
}
