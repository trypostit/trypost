<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Models\ShareLink;
use App\Services\Social\Telegram\TelegramApi;
use App\Services\Social\Telegram\TelegramConnectCode;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TelegramController extends SocialController
{
    private const int CODE_LIFETIME_MINUTES = 15;

    protected SocialPlatform $platform = SocialPlatform::Telegram;

    /**
     * Start a connection: issue a signed one-off code the user posts in their
     * channel (`/connect <code>`). The code carries the workspace, so the webhook
     * can link the channel without any persisted state. The returned `nonce` lets
     * the UI recognise its own connection on the broadcast channel.
     */
    public function connect(Request $request): JsonResponse
    {
        $this->ensurePlatformEnabled();

        $shareLink = $request->attributes->get(ShareLink::class);

        if ($shareLink instanceof ShareLink) {
            return $this->shareLinkCode($request, $shareLink);
        }

        $workspace = $request->user()->currentWorkspace;
        abort_if($workspace === null, SymfonyResponse::HTTP_CONFLICT, 'No active workspace.');

        $this->authorize('manageAccounts', $workspace);

        $expiresAt = now()->addMinutes(self::CODE_LIFETIME_MINUTES);
        $code = TelegramConnectCode::issue($workspace->id, $expiresAt, $this->validatedReconnectId($request, $workspace));

        return $this->codeResponse($code, $expiresAt);
    }

    /**
     * A code started from a share link dies with the link, and only the browser
     * that asked for it may read how it ended.
     */
    private function shareLinkCode(Request $request, ShareLink $shareLink): JsonResponse
    {
        abort_unless($shareLink->isUsable(), SymfonyResponse::HTTP_GONE);

        $expiresAt = $shareLink->expires_at->min(now()->addMinutes(self::CODE_LIFETIME_MINUTES));
        $code = TelegramConnectCode::issue($shareLink->workspace_id, $expiresAt, shareLinkId: $shareLink->id);

        $request->session()->push("share_links.{$shareLink->id}.telegram", data_get(TelegramConnectCode::decode($code), 'nonce'));

        return $this->codeResponse($code, $expiresAt);
    }

    private function codeResponse(string $code, CarbonInterface $expiresAt): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'nonce' => data_get(TelegramConnectCode::decode($code), 'nonce'),
            'bot_username' => config('trypost.platforms.telegram.bot_username'),
            'bot_url' => TelegramApi::botUrl(),
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }
}
