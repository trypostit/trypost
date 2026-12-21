<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Uri;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;

final class FakeStripeReadClient implements ClientInterface
{
    public int $requests = 0;

    /**
     * @param  array<string, array{0: ?int, 1: string, 2?: int, currency?: string, tiers?: list<array{up_to: ?int, unit_amount: int, flat_amount?: int}>, currency_options?: array<string, array{tiers: list<array{up_to: ?int, unit_amount: int, flat_amount?: int}>}>}>  $prices
     * @param  list<array<string, mixed>>  $subscriptions
     */
    public function __construct(
        private readonly array $prices,
        private readonly array $subscriptions,
        private readonly bool $down,
    ) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $this->requests++;

        if ($this->down) {
            throw ApiConnectionException::factory('Stripe is unreachable.');
        }

        $segments = Uri::of($absUrl)->pathSegments();

        if ($segments->get(1) === 'prices') {
            return $this->price((string) $segments->get(2));
        }

        return $this->response([
            'object' => 'list',
            'data' => collect($this->subscriptions)->where('status', data_get($params, 'status'))->values()->all(),
            'has_more' => false,
            'url' => '/v1/subscriptions',
        ]);
    }

    /** @return array{string, int, array<string, string>} */
    private function price(string $id): array
    {
        $price = data_get($this->prices, $id);

        if (blank($price)) {
            return $this->response([
                'error' => ['type' => 'invalid_request_error', 'message' => "No such price: '{$id}'"],
            ], 404);
        }

        return $this->response([
            'id' => $id,
            'object' => 'price',
            'billing_scheme' => filled(data_get($price, 'tiers')) ? 'tiered' : 'per_unit',
            'tiers_mode' => filled(data_get($price, 'tiers')) ? 'graduated' : null,
            'currency' => data_get($price, 'currency', 'usd'),
            'tiers' => data_get($price, 'tiers'),
            'currency_options' => data_get($price, 'currency_options'),
            'unit_amount' => data_get($price, 0),
            'recurring' => [
                'interval' => data_get($price, 1),
                'interval_count' => data_get($price, 2, 1),
            ],
        ]);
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
