<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Inbox\CreateInboxCannedResponse;
use App\Actions\Inbox\DeleteInboxCannedResponse;
use App\Actions\Inbox\ListInboxCannedResponses;
use App\Actions\Inbox\UpdateInboxCannedResponse;
use App\Http\Requests\Api\Inbox\DestroyInboxCannedResponseRequest;
use App\Http\Requests\Api\Inbox\ListInboxCannedResponsesRequest;
use App\Http\Requests\Api\Inbox\StoreInboxCannedResponseRequest;
use App\Http\Requests\Api\Inbox\UpdateInboxCannedResponseRequest;
use App\Http\Resources\Api\InboxCannedResponseResource;
use App\Models\InboxCannedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;

class InboxCannedResponseController extends Controller
{
    public function index(ListInboxCannedResponsesRequest $request): AnonymousResourceCollection
    {
        $workspace = $request->user()->currentWorkspace;
        $search = $request->search();

        return InboxCannedResponseResource::collection(
            ListInboxCannedResponses::execute($workspace, $search)->paginate((int) config('app.pagination.default'))
        );
    }

    public function store(StoreInboxCannedResponseRequest $request): JsonResponse
    {
        $cannedResponse = CreateInboxCannedResponse::execute($request->user()->currentWorkspace, $request->validated());

        return (new InboxCannedResponseResource($cannedResponse))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateInboxCannedResponseRequest $request, InboxCannedResponse $cannedResponse): InboxCannedResponseResource
    {
        return new InboxCannedResponseResource(UpdateInboxCannedResponse::execute($cannedResponse, $request->validated()));
    }

    public function destroy(DestroyInboxCannedResponseRequest $request, InboxCannedResponse $cannedResponse): HttpResponse
    {
        DeleteInboxCannedResponse::execute($cannedResponse);

        return response()->noContent();
    }
}
