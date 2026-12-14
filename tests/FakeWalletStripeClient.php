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

    public string $invoiceStatus = 'draft';

    public int $invoicesCreated = 0;

    public int $failingAttachments = 0;

    /** @var array<string, string> */
    public array $invoiceReplays = [];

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

        if ($segments->get(1) === 'invoices') {
            return $this->invoice($method, $segments->get(3), $headers);
        }

        return $this->response(match ($segments->get(1)) {
            'customers' => ['id' => 'cus_wallet', 'object' => 'customer', 'currency' => $this->customerCurrency],
            'checkout' => ['id' => 'cs_wallet', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_wallet'],
            'payment_intents' => data_get($this->paymentIntents, $segments->get(2)),
            'charges' => data_get($this->charges, $segments->get(2)),
            'invoiceitems' => ['id' => 'ii_wallet', 'object' => 'invoiceitem'],
        });
    }

    public function issuedInvoice(string $paymentIntentId, string $status): void
    {
        $this->invoiceReplays["wallet-top-up-invoice:{$paymentIntentId}"] = $this->invoiceBody('draft');
        $this->invoicesCreated = 1;
        $this->invoiceStatus = $status;
    }

    /**
     * @return list<array{method: string, path: string, params: array<string, mixed>, headers: list<string>}>
     */
    public function invoiceRequests(): array
    {
        return collect($this->requests)->filter(fn (array $request): bool => Str::startsWith($request['path'], 'v1/invoice'))->values()->all();
    }

    /**
     * @param  list<string>  $headers
     * @return array{string, int, array<string, string>}
     */
    private function invoice(string $method, ?string $action, array $headers): array
    {
        if ($method === 'post' && blank($action)) {
            return [$this->createInvoice($this->idempotencyKey($headers)), Response::HTTP_OK, []];
        }

        if ($action === 'finalize' && $this->invoiceStatus !== 'draft') {
            return $this->response(['error' => ['type' => 'invalid_request_error', 'message' => 'This invoice is already finalized.']], Response::HTTP_BAD_REQUEST);
        }

        if ($action === 'attach_payment' && $this->failingAttachments > 0) {
            $this->failingAttachments--;

            return $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $this->invoiceStatus = match ($action) {
            null => $this->invoiceStatus,
            'finalize' => 'open',
            'attach_payment' => 'paid',
        };

        return [$this->invoiceBody($this->invoiceStatus), Response::HTTP_OK, []];
    }

    private function createInvoice(string $idempotencyKey): string
    {
        if (filled(data_get($this->invoiceReplays, $idempotencyKey))) {
            return $this->invoiceReplays[$idempotencyKey];
        }

        $this->invoicesCreated++;

        return $this->invoiceReplays[$idempotencyKey] = $this->invoiceBody($this->invoiceStatus);
    }

    private function invoiceBody(string $status): string
    {
        return json_encode(['id' => 'in_wallet', 'object' => 'invoice', 'status' => $status], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<string>  $headers
     */
    private function idempotencyKey(array $headers): string
    {
        return Str::after((string) collect($headers)->first(fn (string $header): bool => Str::startsWith($header, 'Idempotency-Key: ')), 'Idempotency-Key: ');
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
