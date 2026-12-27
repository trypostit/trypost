<?php

declare(strict_types=1);

namespace App\Services\Inbox\Concerns;

use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\SocialAccount;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\Meta\GraphError;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

trait MetaGraphRequests
{
    use InboxHttpClient;

    abstract protected function graphException(SocialAccount $account, Response $response): SocialPublishException;

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function graphGet(SocialAccount $account, string $url, array $query = []): array
    {
        $parameters = $this->withToken($account, $query);

        return $this->graphResult($account, $this->reach(fn (): Response => $this->readingHttp()->get($url, $parameters)));
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    protected function graphPost(SocialAccount $account, string $url, array $form = []): array
    {
        $parameters = $this->withToken($account, $form);

        return $this->graphResult($account, $this->reach(fn (): Response => $this->readingHttp()->asForm()->post($url, $parameters)));
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    protected function graphSend(SocialAccount $account, string $url, array $form): array
    {
        $parameters = $this->withToken($account, $form);

        return $this->graphResult($account, $this->reach(fn (): Response => $this->sendingHttp()->asForm()->post($url, $parameters)));
    }

    /** @return array<string, mixed> */
    protected function graphDelete(SocialAccount $account, string $url): array
    {
        $parameters = $this->withToken($account, []);

        return $this->graphResult($account, $this->reach(fn (): Response => $this->readingHttp()->withQueryParameters($parameters)->delete($url)));
    }

    /**
     * Graph answers code 100, subcode 33 both when an item is gone and when
     * the token lost access to the whole account, so an item that answers it
     * is skipped only while a read of the account itself still works.
     */
    protected function skipsMissingItem(SocialAccount $account, string $graphApi, SocialPublishException $exception): bool
    {
        $body = json_decode((string) $exception->rawResponse, true);

        if (! GraphError::isMissingObject(is_array($body) ? $body : null)) {
            return false;
        }

        try {
            $this->graphGet($account, "{$graphApi}/me", ['fields' => 'id']);
        } catch (SocialPublishException) {
            return false;
        }

        return true;
    }

    /**
     * Subscribes the app to a Page's webhook fields without dropping the
     * fields it already has there: a POST replaces the whole list, and the
     * comment and message setups each add their own.
     *
     * @see https://developers.facebook.com/docs/graph-api/reference/page/subscribed_apps/
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function subscribePageFields(SocialAccount $account, string $graph, string $pageId, array $fields): array
    {
        $appId = (string) config('services.facebook.client_id');
        $current = collect((array) data_get($this->graphGet($account, "{$graph}/{$pageId}/subscribed_apps"), 'data', []))
            ->first(fn (mixed $app): bool => filled($appId) && (string) data_get($app, 'id') === $appId);

        return $this->graphPost($account, "{$graph}/{$pageId}/subscribed_apps", [
            'subscribed_fields' => collect([...(array) data_get($current, 'subscribed_fields', []), ...$fields])->unique()->implode(','),
        ]);
    }

    /**
     * A connection failure message carries the full URL, access token
     * included, so it is replaced before it can reach a log or a stored error.
     *
     * @param  Closure(): Response  $send
     */
    private function reach(Closure $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException) {
            throw new PlatformUnavailableException('Meta Graph API could not be reached');
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function withToken(SocialAccount $account, array $parameters): array
    {
        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        return [
            ...Arr::where($parameters, fn (mixed $value): bool => filled($value)),
            'access_token' => (string) $account->access_token,
        ];
    }

    /** @return array<string, mixed> */
    private function graphResult(SocialAccount $account, Response $response): array
    {
        if ($response->successful()) {
            return (array) $response->json();
        }

        $code = (int) data_get($response->json(), 'error.code');

        if ($response->status() === SymfonyResponse::HTTP_UNAUTHORIZED || $code === 190) {
            throw new TokenExpiredException((string) data_get($response->json(), 'error.message', 'Meta token rejected'), (string) $code);
        }

        if (GraphError::isTransientFailure($response) || collect(GraphError::RATE_LIMIT_CODES)->containsStrict($code)) {
            throw new PlatformUnavailableException('Meta Graph API is unavailable', $response->status());
        }

        throw $this->graphException($account, $response);
    }
}
