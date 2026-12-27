<?php

declare(strict_types=1);

namespace App\Services\Social\Meta;

use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;

/**
 * Interprets Meta Graph API (Facebook / Instagram / Threads) error responses
 * for the connection-health path (ConnectionVerifier's verify/refresh calls
 * against `/me` and `/refresh_access_token`). Does not cover the much larger,
 * platform-specific content-publishing error maps in
 * FacebookPublishException/InstagramPublishException/ThreadsPublishException.
 *
 * Meta returns rate-limit and transient failures as an ordinary HTTP 4xx with
 * type "OAuthException", so neither the HTTP status nor the error type alone
 * can tell a dead token from a throttle. Two independent rate-limit systems
 * exist and both must be treated as transient:
 *
 * - Platform Rate Limits (app/user access tokens — Instagram and Threads
 *   accounts in this app): code 4 "app rate limit", code 17 "user rate
 *   limit". https://developers.facebook.com/docs/graph-api/guides/error-handling/
 * - Business Use Case (BUC) Rate Limits (Page/system-user tokens — Facebook
 *   and InstagramFacebook accounts here use Page tokens): code 80001 "Pages
 *   API", code 80002 "Instagram Platform", and code 32 "Pages API with a User
 *   token" — which the connect flow hits, since the portfolio walk reads
 *   /me/accounts, /me/businesses and the owned_pages / client_pages edges with
 *   the user token straight from OAuth. Unlike Platform Rate Limits, BUC
 *   rejections come back as an ordinary HTTP 400, not 429. BUC also covers
 *   several other Meta products (Marketing API, WhatsApp, Messenger, ...)
 *   with their own 80000-series codes — irrelevant here since this app never
 *   calls those APIs; add a code only once we actually call the surface it
 *   belongs to, verified against the table below, not guessed.
 *   https://developers.facebook.com/docs/graph-api/overview/rate-limiting/
 * - Generic transient upstream problems: code 1, code 2.
 *
 * Only a known transient code (or a body Meta didn't return as parseable
 * JSON at all — a WAF block page, a truncated response, a gateway hiccup —
 * which carries no confirmed rejection either) means the failure isn't a
 * confirmed rejection. Every other 4xx — including error codes other than
 * 190, which Meta also uses to signal a dead token (e.g. code 100 seen on a
 * genuinely revoked Threads token) — means the account needs to be
 * reconnected.
 */
class GraphError
{
    private const int PERMISSION_DENIED_CODE = 200;

    private const int LAST_PERMISSION_CODE = 299;

    private const int API_PERMISSION_DENIED_CODE = 10;

    private const int MESSAGES_ACCESS_DISABLED_SUBCODE = 2534041;

    private const int INVALID_PARAMETER_CODE = 100;

    private const int MISSING_OBJECT_SUBCODE = 33;

    private const array OUTSIDE_MESSAGING_WINDOW_SUBCODES = [2018278, 2534022];

    /**
     * Codes Meta uses for rate-limit and other transient upstream problems.
     * These must never disconnect a still-valid token.
     */
    private const TRANSIENT_CODES = [1, 2, 4, 17, 32, 80001, 80002];

    /**
     * Graph codes that say a limit was reached: Platform Rate Limits 4, 17,
     * 32 and 613 (custom rate limit), 341 (application limit reached), and the
     * Business Use Case codes 80001 (Pages) and 80002 (Instagram).
     *
     * @var list<int>
     */
    public const array RATE_LIMIT_CODES = [4, 17, 32, 341, 613, 80001, 80002];

    /**
     * The limit codes Meta documents as the account's own: 17 (the user whose
     * token is used), 80001 (the Page's BUC limit) and 80002 (the Instagram
     * professional account's BUC limit). 4 and 341 are the app's, 32 is "the
     * user or the app" and 613 is an unnamed custom limit.
     *
     * @var list<int>
     */
    public const array ACCOUNT_RATE_LIMIT_CODES = [17, 80001, 80002];

    /**
     * "The account owner has disabled access to instagram direct messages."
     *
     * @see https://developers.facebook.com/docs/messenger-platform/error-codes
     */
    public static function isMessagesAccessDisabled(Response $response): bool
    {
        return (int) data_get($response->json(), 'error.code') === self::PERMISSION_DENIED_CODE
            && (int) data_get($response->json(), 'error.error_subcode') === self::MESSAGES_ACCESS_DISABLED_SUBCODE;
    }

    /**
     * "This message is sent outside of allowed window."
     *
     * @see https://developers.facebook.com/docs/messenger-platform/error-codes
     */
    public static function isOutsideMessagingWindow(Response $response): bool
    {
        return (int) data_get($response->json(), 'error.code') === self::API_PERMISSION_DENIED_CODE
            && collect(self::OUTSIDE_MESSAGING_WINDOW_SUBCODES)->containsStrict((int) data_get($response->json(), 'error.error_subcode'));
    }

    /**
     * "API Permission Denied" (10) and the "API Permission" range (200-299):
     * the token lacks a permission the call needs.
     *
     * @see https://developers.facebook.com/docs/graph-api/guides/error-handling/
     *
     * @param  array<string, mixed>|null  $body
     */
    /**
     * Code 100, subcode 33: the object does not exist, or the token can no
     * longer read it. Graph gives the same answer for both.
     *
     * @param  array<string, mixed>|null  $body
     */
    public static function isMissingObject(?array $body): bool
    {
        return (int) data_get($body, 'error.code') === self::INVALID_PARAMETER_CODE
            && (int) data_get($body, 'error.error_subcode') === self::MISSING_OBJECT_SUBCODE;
    }

    public static function isPermissionDenied(?array $body): bool
    {
        $code = (int) data_get($body, 'error.code');

        return $code === self::API_PERMISSION_DENIED_CODE
            || ($code >= self::PERMISSION_DENIED_CODE && $code <= self::LAST_PERMISSION_CODE);
    }

    /**
     * Whether the given Meta Graph error body is a known rate-limit or
     * transient upstream problem, as opposed to a confirmed rejection
     * (dead token, bad request, permission denied, etc.). A body that
     * doesn't parse as JSON is treated as transient too — we have no
     * confirmed rejection from Meta to act on.
     *
     * @param  array<string, mixed>|null  $body
     */
    public static function isTransient(?array $body): bool
    {
        return $body === null || in_array(data_get($body, 'error.code'), self::TRANSIENT_CODES, true);
    }

    public static function isRateLimit(Response $response): bool
    {
        return $response->tooManyRequests()
            || collect(self::RATE_LIMIT_CODES)->containsStrict($response->json('error.code'));
    }

    /**
     * Whether a failed Meta Graph API response — status and body together —
     * represents a transient problem that must not disconnect a still-valid
     * token, as opposed to a confirmed rejection.
     */
    public static function isTransientFailure(Response $response): bool
    {
        return $response->serverError()
            || $response->status() === 429
            || self::isTransient(is_array($body = $response->json()) ? $body : null);
    }

    /**
     * Classify a failed Meta Graph "/me" verify call into the exception the
     * caller should throw: a rate-limit or other transient upstream problem
     * must not disconnect a still-valid token, but every other rejection —
     * including error codes other than 190, which Meta also uses to signal a
     * dead token — means the account genuinely needs to be reconnected.
     */
    public static function classifyVerifyFailure(Response $response, string $label): PlatformUnavailableException|TokenExpiredException
    {
        if (self::isTransientFailure($response)) {
            return new PlatformUnavailableException(
                "{$label} API returned {$response->status()} during verification",
                $response->status(),
            );
        }

        return new TokenExpiredException("{$label} access token is invalid or expired");
    }
}
