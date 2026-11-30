<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\ShareLink\SendShareLinkEmailRequest;
use App\Jobs\ShareLink\SendShareLinkEmail;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ShareLinkEmailController extends Controller
{
    public function store(SendShareLinkEmailRequest $request, ShareLink $shareLink): JsonResponse
    {
        abort_unless($shareLink->workspace_id === $request->user()->current_workspace_id, Response::HTTP_NOT_FOUND);
        abort_unless($shareLink->isUsable(), Response::HTTP_GONE);

        SendShareLinkEmail::dispatch($shareLink, $request->validated('email'));

        return response()->json(null, Response::HTTP_ACCEPTED);
    }
}
