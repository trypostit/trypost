<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Billing\ReserveChannels;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Http\Requests\Auth\StartTelegramConnectionRequest;
use App\Services\Social\Telegram\TelegramApi;
use App\Services\Social\Telegram\TelegramConnectCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TelegramController extends SocialController
{
    protected SocialPlatform $platform = SocialPlatform::Telegram;

    /**
     * Start a connection: issue a signed one-off code the user posts in their
     * channel (`/connect <code>`). The code carries the workspace, so the webhook
     * can link the channel without any persisted state. The returned `nonce` lets
     * the UI recognise its own connection on the broadcast channel.
     */
    public function connect(StartTelegramConnectionRequest $request): JsonResponse
    {
        $this->ensurePlatformEnabled();

        $workspace = $request->user()->currentWorkspace;
        abort_if($workspace === null, SymfonyResponse::HTTP_CONFLICT, 'No active workspace.');

        $this->authorize('manageAccounts', $workspace);

        $reconnectId = $this->validatedReconnectId($request, $workspace);

        try {
            app(ReserveChannels::class)->execute(
                $workspace->account,
                $request->user(),
                blank($reconnectId) ? 1 : 0,
                $request->boolean('confirm_charge'),
                fn (): null => null,
            );
        } catch (ChannelChargeRefused $e) {
            if (filled($e->awaitingConsent)) {
                return response()->json(['charge' => $e->awaitingConsent->toArray()], SymfonyResponse::HTTP_CONFLICT);
            }

            throw ValidationException::withMessages(['confirm_charge' => $e->getMessage()]);
        }

        $expiresAt = now()->addMinutes(15);
        $code = TelegramConnectCode::issue($workspace->id, $expiresAt, $reconnectId);

        return response()->json([
            'code' => $code,
            'nonce' => data_get(TelegramConnectCode::decode($code), 'nonce'),
            'bot_username' => config('trypost.platforms.telegram.bot_username'),
            'bot_url' => TelegramApi::botUrl(),
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }
}
