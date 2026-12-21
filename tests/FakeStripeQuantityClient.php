<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Uri;
use Stripe\HttpClient\ClientInterface;

final class FakeStripeQuantityClient implements ClientInterface
{
    /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
    public array $requests = [];

    private ?int $pendingQuantity = null;

    public function __construct(
        private int $quantity,
        private readonly bool $cardDeclines = false,
    ) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $segments = Uri::of($absUrl)->pathSegments();
        $this->requests[] = ['method' => $method, 'path' => $segments->slice(1)->implode('/'), 'params' => $params];

        if ($segments->get(1) === 'invoices') {
            $this->pendingQuantity = null;

            return $this->response(['id' => $segments->get(2), 'object' => 'invoice', 'status' => 'void']);
        }

        if ($segments->get(1) === 'subscription_items') {
            return $this->updateItem((string) $segments->get(2), $params);
        }

        if ($method === 'post' && data_get($params, 'payment_behavior') === 'pending_if_incomplete' && filled(data_get($params, 'quantity'))) {
            return $this->response([
                'error' => [
                    'type' => 'invalid_request_error',
                    'message' => 'When `payment_behavior` is set to `pending_if_incomplete`, you can only pass supported params. `quantity` is not supported.',
                ],
            ], 400);
        }

        return $this->response($this->subscription((string) $segments->get(2)));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function updateItem(string $id, array $params): array
    {
        $requested = (int) data_get($params, 'quantity');

        if ($this->cardDeclines && $requested > $this->quantity) {
            $this->pendingQuantity = $requested;
        } else {
            $this->quantity = $requested;
        }

        return $this->response(['id' => $id, 'object' => 'subscription_item', 'quantity' => $this->quantity]);
    }

    /** @return array<string, mixed> */
    private function subscription(string $id): array
    {
        return [
            'id' => $id,
            'object' => 'subscription',
            'status' => 'active',
            'quantity' => $this->quantity,
            'items' => ['object' => 'list', 'data' => [['id' => 'si_channels', 'object' => 'subscription_item', 'quantity' => $this->quantity]]],
            'latest_invoice' => transform($this->pendingQuantity, fn (): string => 'in_pending'),
            'pending_update' => transform($this->pendingQuantity, fn (int $quantity): array => [
                'subscription_items' => [['id' => 'si_channels', 'quantity' => $quantity]],
            ]),
        ];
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
