<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Uri;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

final class FakeStripeInvoiceClient implements ClientInterface
{
    /** @var list<string> */
    public array $requests = [];

    /** @var array<string, int> */
    public array $busyResponses = [];

    public string $busyCode = 'lock_timeout';

    /**
     * @param  array<string, array<string, mixed>>  $invoices
     * @param  array<string, array<string, mixed>>  $paymentIntents
     * @param  array<string, string>  $invoiceByPaymentIntent
     */
    public function __construct(
        private readonly array $invoices,
        private readonly array $paymentIntents,
        private readonly array $invoiceByPaymentIntent,
        private readonly ?string $errorCode,
    ) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $segments = Uri::of($absUrl)->pathSegments();
        $resource = $segments->get(1);
        $id = $segments->get(2);
        $this->requests[] = $resource;

        if (filled($this->errorCode)) {
            return $this->error($this->errorCode, Response::HTTP_BAD_REQUEST);
        }

        if (data_get($this->busyResponses, $resource, 0) > 0) {
            $this->busyResponses[$resource]--;

            return $this->error($this->busyCode, Response::HTTP_TOO_MANY_REQUESTS);
        }

        if ($resource === 'invoice_payments') {
            return $this->list(collect([data_get($this->invoiceByPaymentIntent, data_get($params, 'payment.payment_intent'))])
                ->filter()
                ->map(fn (string $invoiceId): array => ['object' => 'invoice_payment', 'invoice' => $invoiceId])
                ->values()
                ->all());
        }

        if ($resource === 'invoices' && blank($id)) {
            return $this->list(collect($this->invoices)->values()->all());
        }

        $found = data_get(['invoices' => $this->invoices, 'payment_intents' => $this->paymentIntents], "{$resource}.{$id}");

        if (blank($found)) {
            return $this->error('resource_missing', Response::HTTP_NOT_FOUND);
        }

        return $this->response($found, Response::HTTP_OK);
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    private function list(array $data): array
    {
        return $this->response(['object' => 'list', 'data' => $data, 'has_more' => false, 'url' => '/v1/list'], Response::HTTP_OK);
    }

    /**
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    private function error(string $code, int $status): array
    {
        return $this->response(['error' => ['type' => 'invalid_request_error', 'code' => $code, 'message' => $code]], $status);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    private function response(array $body, int $status): array
    {
        return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
    }
}
