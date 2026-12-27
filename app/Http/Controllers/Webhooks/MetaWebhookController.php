<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\Inbox\HandleMetaWebhook;
use App\Support\Inbox\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class MetaWebhookController extends Controller
{
    /**
     * Meta's subscription check. PHP reads the dotted `hub.*` query keys as `hub_*`.
     *
     * @see https://developers.facebook.com/docs/graph-api/webhooks/getting-started
     */
    public function verify(Request $request): Response
    {
        $challenge = $request->query('hub_challenge');

        abort_unless($this->acceptsVerification($request) && is_string($challenge), SymfonyResponse::HTTP_FORBIDDEN);

        return response($challenge, SymfonyResponse::HTTP_OK)->header('Content-Type', 'text/plain');
    }

    private function acceptsVerification(Request $request): bool
    {
        $token = (string) config('trypost.inbox.webhooks.meta_verify_token');
        $sentToken = $request->query('hub_verify_token');

        if (blank($token) || $request->query('hub_mode') !== 'subscribe') {
            return false;
        }

        if (! is_string($sentToken)) {
            return false;
        }

        return hash_equals($token, $sentToken);
    }

    public function store(Request $request): Response
    {
        if (! WebhookSignature::meta($request)) {
            if (Cache::add('inbox:meta-webhook-signature-logged', true, now()->addHour())) {
                Log::error('Meta webhook signature rejected', ['headers' => collect($request->headers->all())->keys()->all()]);
            }

            abort(SymfonyResponse::HTTP_UNAUTHORIZED);
        }

        $payload = (array) $request->json()->all();

        if (HandleMetaWebhook::isRelevant($payload)) {
            HandleMetaWebhook::dispatch($payload);
        }

        return response('', SymfonyResponse::HTTP_OK);
    }
}
