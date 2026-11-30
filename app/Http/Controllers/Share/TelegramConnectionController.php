<?php

declare(strict_types=1);

namespace App\Http\Controllers\Share;

use App\Http\Controllers\Controller;
use App\Models\ShareLink;
use App\Services\Social\Telegram\TelegramConnectResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TelegramConnectionController extends Controller
{
    public function show(Request $request, string $token, string $nonce): JsonResponse
    {
        $link = ShareLink::findByToken($token);
        $nonces = collect($request->session()->get("share_links.{$link?->id}.telegram", []));

        abort_unless(filled($link) && $nonces->contains($nonce), Response::HTTP_NOT_FOUND);

        $result = TelegramConnectResult::for($nonce);
        $accountId = data_get($result, 'account_id');

        if (filled($accountId)) {
            $key = "share_links.{$link->id}.connected";
            $request->session()->put($key, collect($request->session()->get($key, []))->push($accountId)->unique()->values()->all());
        }

        return response()->json([
            'status' => data_get($result, 'status'),
            'reason' => data_get($result, 'reason'),
        ]);
    }
}
