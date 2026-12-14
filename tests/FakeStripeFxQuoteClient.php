<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;

final class FakeStripeFxQuoteClient implements ClientInterface
{
    /** @var list<array{method: string, params: array<string, mixed>, headers: array<string, string>}> */
    public array $requests = [];

    public ?Closure $whileQuoting = null;

    public bool $unreachable = false;

    /** @var array<string, mixed>|null */
    public ?array $answer = null;

    private readonly ClientInterface $inner;

    public function __construct(public ?float $rate)
    {
        $this->inner = ApiRequestor::httpClient();
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        if (Uri::of($absUrl)->path() !== 'v1/fx_quotes') {
            return $this->inner->request($method, $absUrl, $headers, $params, $hasFile, $apiMode, $maxNetworkRetries);
        }

        $this->requests[] = ['method' => $method, 'params' => $params, 'headers' => $this->headers($headers)];

        if (filled($this->whileQuoting)) {
            ($this->whileQuoting)();
        }

        if ($this->unreachable) {
            throw ApiConnectionException::factory('Stripe is unreachable.');
        }

        if (filled($this->answer)) {
            return $this->response($this->answer);
        }

        if (blank($this->rate)) {
            return $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);
        }

        return $this->response([
            'id' => 'fxq_wallet',
            'object' => 'fx_quote',
            'lock_duration' => 'none',
            'to_currency' => 'brl',
            'rates' => ['usd' => [
                'exchange_rate' => round($this->rate * 0.98, 5),
                'rate_details' => ['base_rate' => $this->rate, 'duration_premium' => 0, 'fx_fee_rate' => 0.02, 'reference_rate' => $this->rate, 'reference_rate_provider' => 'ecb'],
            ]],
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function headers(array $headers): array
    {
        return collect($headers)
            ->mapWithKeys(fn (string $header): array => [Str::before($header, ':') => Str::trim(Str::after($header, ':'))])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{string, int, array<string, string>}
     */
    private function response(array $body, int $status = 200): array
    {
        return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
    }
}
