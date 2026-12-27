<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\SavedReply\CreateSavedReply;
use App\Actions\SavedReply\DeleteSavedReply;
use App\Actions\SavedReply\ListSavedReplies;
use App\Actions\SavedReply\UpdateSavedReply;
use App\Http\Requests\Api\SavedReply\DestroySavedReplyRequest;
use App\Http\Requests\Api\SavedReply\ListSavedRepliesRequest;
use App\Http\Requests\Api\SavedReply\StoreSavedReplyRequest;
use App\Http\Requests\Api\SavedReply\UpdateSavedReplyRequest;
use App\Http\Resources\Api\SavedReplyResource;
use App\Models\WorkspaceSavedReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;

class SavedReplyController extends Controller
{
    public function index(ListSavedRepliesRequest $request): AnonymousResourceCollection
    {
        $workspace = $request->user()->currentWorkspace;
        $search = $request->search();

        return SavedReplyResource::collection(
            ListSavedReplies::execute($workspace, $search)->paginate((int) config('app.pagination.default'))
        );
    }

    public function store(StoreSavedReplyRequest $request): JsonResponse
    {
        $savedReply = CreateSavedReply::execute($request->user()->currentWorkspace, $request->validated());

        return (new SavedReplyResource($savedReply))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateSavedReplyRequest $request, WorkspaceSavedReply $savedReply): SavedReplyResource
    {
        return new SavedReplyResource(UpdateSavedReply::execute($savedReply, $request->validated()));
    }

    public function destroy(DestroySavedReplyRequest $request, WorkspaceSavedReply $savedReply): HttpResponse
    {
        DeleteSavedReply::execute($savedReply);

        return response()->noContent();
    }
}
