<?php

declare(strict_types=1);

namespace App\Http\Controllers\Share;

use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Auth\BlueskyController;
use App\Http\Controllers\Auth\MastodonController;
use App\Http\Controllers\Auth\SocialConnectionController;
use App\Http\Controllers\Controller;
use App\Models\ShareLink;
use App\Services\Http\SafeHttpFetcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

class ChannelConnectionController extends Controller
{
    private const array FORM_PLATFORMS = [Platform::Bluesky, Platform::Mastodon];

    public function create(Request $request, string $token, string $platform): Response
    {
        $link = $this->usableLink($token);

        if (blank($link)) {
            return redirect()->route('share.show', $token);
        }

        $network = $this->startablePlatform($link, $platform);
        $request->attributes->set(ShareLink::class, $link);

        return Router::toResponse($request, SocialConnectionController::network($network)->connect($request));
    }

    public function store(Request $request, string $token, string $platform): Response
    {
        $link = $this->usableLink($token);

        if (blank($link)) {
            return redirect()->route('share.show', $token);
        }

        $network = $this->startablePlatform($link, $platform);

        abort_unless(collect(self::FORM_PLATFORMS)->contains($network), Response::HTTP_NOT_FOUND);

        $request->attributes->set(ShareLink::class, $link);

        if ($network === Platform::Bluesky) {
            return app(BlueskyController::class)->store($request);
        }

        return app(MastodonController::class)->authorizeInstance($request, app(SafeHttpFetcher::class));
    }

    private function usableLink(string $token): ?ShareLink
    {
        $link = ShareLink::findByToken($token);

        abort_if(blank($link), Response::HTTP_NOT_FOUND);

        if (! $link->isUsable()) {
            return null;
        }

        return $link;
    }

    private function startablePlatform(ShareLink $link, string $value): Platform
    {
        $platform = Platform::tryFrom($value);

        abort_unless(
            filled($platform) && $platform->isEnabled() && $link->allowsPlatform($platform) && $this->startsOnItsOwn($platform),
            Response::HTTP_NOT_FOUND,
        );

        return $platform;
    }

    private function startsOnItsOwn(Platform $platform): bool
    {
        if ($platform->network() === Platform::Instagram->network()) {
            return collect(Platform::instagramConnectMethods())->contains($platform->value);
        }

        return $platform->isConnectable() && $platform !== Platform::Telegram;
    }
}
