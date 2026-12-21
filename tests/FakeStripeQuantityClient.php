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
        private string $price = 'price_channels',
        private bool $cancelAtPeriodEnd = false,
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

        if ($method === 'post' && filled(data_get($params, 'items'))) {
            return $this->swap($segments->get(2), $params);
        }

        if ($method === 'post' && filled(data_get($params, 'cancel_at')) && filled(data_get($params, 'cancel_at_period_end'))) {
            return $this->response([
                'error' => ['type' => 'invalid_request_error', 'message' => 'Received both cancel_at_period_end and cancel_at parameters. Please pass in only one.'],
            ], 400);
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
    private function swap(string $id, array $params): array
    {
        if ($this->cardDeclines) {
            return $this->response([
                'error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.'],
            ], 402);
        }

        $kept = collect(data_get($params, 'items'))->first(fn (array $item): bool => blank(data_get($item, 'deleted')));
        $this->price = (string) data_get($kept, 'price');
        $this->quantity = (int) data_get($kept, 'quantity');
        $this->cancelAtPeriodEnd = filter_var(data_get($params, 'cancel_at_period_end', $this->cancelAtPeriodEnd), FILTER_VALIDATE_BOOLEAN);

        return $this->response($this->subscription($id));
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
            'cancel_at_period_end' => $this->cancelAtPeriodEnd,
            'quantity' => $this->quantity,
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_channels',
                'object' => 'subscription_item',
                'quantity' => $this->quantity,
                'price' => ['id' => $this->price, 'object' => 'price', 'product' => 'prod_channels', 'recurring' => ['usage_type' => 'licensed']],
            ]]],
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
