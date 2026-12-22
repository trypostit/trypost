<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

final class FakeWalletStripeClient implements ClientInterface
{
    /** @var list<array{method: string, path: string, params: array<string, mixed>, headers: list<string>}> */
    public array $requests = [];

    /**
     * @param  array<string, array<string, mixed>>  $paymentIntents
     * @param  array<string, array<string, mixed>>  $charges
     */
    public function __construct(public array $paymentIntents, public int $failingRequests, public array $charges, public ?string $customerCurrency) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $segments = Uri::of($absUrl)->pathSegments();
        $this->requests[] = ['method' => $method, 'path' => $segments->implode('/'), 'params' => $params, 'headers' => $headers];

        if ($this->failingRequests > 0) {
            $this->failingRequests--;

            return $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->response(match ($segments->get(1)) {
            'customers' => ['id' => 'cus_wallet', 'object' => 'customer', 'currency' => $this->customerCurrency],
            'checkout' => ['id' => 'cs_wallet', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_wallet'],
            'payment_intents' => data_get($this->paymentIntents, $segments->get(2)),
            'charges' => data_get($this->charges, $segments->get(2)),
        });
    }

    /**
     * @return list<array{method: string, path: string, params: array<string, mixed>, headers: list<string>}>
     */
    public function invoiceRequests(): array
    {
        return collect($this->requests)->filter(fn (array $request): bool => Str::startsWith($request['path'], 'v1/invoice'))->values()->all();
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{string, int, array<string, string>}
     */
    private function response(?array $body, int $status = Response::HTTP_OK): array
    {
        return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
    }
}
