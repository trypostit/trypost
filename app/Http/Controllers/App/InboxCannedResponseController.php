<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\CreateInboxCannedResponse;
use App\Actions\Inbox\DeleteInboxCannedResponse;
use App\Actions\Inbox\ListInboxCannedResponses;
use App\Actions\Inbox\UpdateInboxCannedResponse;
use App\Http\Requests\App\Inbox\DestroyInboxCannedResponseRequest;
use App\Http\Requests\App\Inbox\ListInboxCannedResponsesRequest;
use App\Http\Requests\App\Inbox\StoreInboxCannedResponseRequest;
use App\Http\Requests\App\Inbox\UpdateInboxCannedResponseRequest;
use App\Http\Resources\App\InboxCannedResponseResource;
use App\Models\InboxCannedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InboxCannedResponseController extends Controller
{
    public function index(ListInboxCannedResponsesRequest $request): Response
    {
        $workspace = $request->user()->currentWorkspace;
        $search = $request->search();

        return Inertia::render('app/canned-responses/Index', [
            'cannedResponses' => Inertia::scroll(fn () => InboxCannedResponseResource::collection(
                ListInboxCannedResponses::execute($workspace, $search)->paginate((int) config('app.pagination.default'))
            ))->matchOn('data.id'),
            'hasData' => $workspace->inboxCannedResponses()->exists(),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function store(StoreInboxCannedResponseRequest $request): RedirectResponse|JsonResponse
    {
        $cannedResponse = CreateInboxCannedResponse::execute($request->user()->currentWorkspace, $request->validated());

        if ($request->expectsJson()) {
            return (new InboxCannedResponseResource($cannedResponse))
                ->response()
                ->setStatusCode(HttpResponse::HTTP_CREATED);
        }

        return back();
    }

    public function update(UpdateInboxCannedResponseRequest $request, InboxCannedResponse $cannedResponse): RedirectResponse|JsonResponse
    {
        $cannedResponse = UpdateInboxCannedResponse::execute($cannedResponse, $request->validated());

        if ($request->expectsJson()) {
            return (new InboxCannedResponseResource($cannedResponse))->response();
        }

        return back();
    }

    public function destroy(DestroyInboxCannedResponseRequest $request, InboxCannedResponse $cannedResponse): RedirectResponse
    {
        DeleteInboxCannedResponse::execute($cannedResponse);

        return back();
    }
}
