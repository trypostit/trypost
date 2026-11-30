<?php

declare(strict_types=1);

namespace App\Http\Controllers\Share;

use App\Enums\ShareLink\Status;
use App\Http\Controllers\Controller;
use App\Http\Resources\Share\ConnectedChannelResource;
use App\Models\ShareLink;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ShareLinkController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $link = ShareLink::findByToken($token);

        abort_if(blank($link), Response::HTTP_NOT_FOUND);

        if (! $link->isUsable()) {
            return Inertia::render('app/share/ChannelConnection', ['status' => $this->unavailableStatus($link)])
                ->toResponse($request)
                ->setStatusCode(Response::HTTP_GONE);
        }

        $connected = $link->socialAccounts()
            ->whereKey($request->session()->get("share_links.{$link->id}.connected", []))
            ->get();

        return Inertia::render('app/share/ChannelConnection', [
            'status' => Status::Active->value,
            'token' => $link->token,
            'workspace' => $link->workspace->name,
            'expiresAt' => $link->expires_at->toIso8601String(),
            'platforms' => $link->platformOptions(),
            'connected' => ConnectedChannelResource::collection($connected)->resolve(),
        ])->toResponse($request);
    }

    private function unavailableStatus(ShareLink $link): string
    {
        $status = $link->status();

        if ($status === Status::Active) {
            return 'unavailable';
        }

        return $status->value;
    }
}
