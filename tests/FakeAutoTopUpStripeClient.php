<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use LogicException;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

final class FakeAutoTopUpStripeClient implements ClientInterface
{
    public string $retrievedIntentStatus = 'succeeded';

    /** @var array<string, mixed> */
    public array $retrievedIntentMetadata = [];

    public ?FakeStripeFxQuoteClient $quote = null;

    public bool $isPaymentMethodReadable = true;

    /** @var array<string, array<string, mixed>> */
    public array $invoices = [];

    /** @var array<string, array<string, mixed>> */
    private array $invoiceReplays = [];

    /** @var array<string, array<string, mixed>> */
    private array $createdIntents = [];

    /** @var list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}> */
    public array $requests = [];

    public function __construct(public string $outcome, public ?Closure $whileCreating) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $segments = Uri::of($absUrl)->pathSegments();
        $path = $segments->implode('/');
        $idempotencyKey = transform(
            collect($headers)->first(fn (string $header): bool => Str::startsWith($header, 'Idempotency-Key: ')),
            fn (string $header): string => Str::after($header, 'Idempotency-Key: '),
        );
        $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params, 'idempotency_key' => $idempotencyKey];

        if ($segments->get(1) === 'payment_methods') {
            return $this->paymentMethod((string) $segments->get(2));
        }

        if ($method === 'post' && $path === 'v1/payment_intents') {
            return $this->createdIntent($params);
        }

        if ($method === 'get' && $segments->get(1) === 'payment_intents' && $segments->count() === 3) {
            return $this->retrievedIntent((string) $segments->get(2));
        }

        if ($method === 'post' && $path === 'v1/invoiceitems') {
            return $this->response(['id' => 'ii_auto', 'object' => 'invoiceitem', ...$params]);
        }

        if ($method === 'post' && $path === 'v1/invoices') {
            return $this->createdInvoice($params, (string) $idempotencyKey);
        }

        if ($segments->get(1) === 'invoices' && $segments->count() >= 3) {
            return $this->invoiceAction($method, (string) $segments->get(2), $segments->get(3));
        }

        throw new LogicException("Unexpected Stripe request: {$method} {$path}");
    }

    /**
     * @return list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}>
     */
    public function paymentIntentRequests(): array
    {
        return collect($this->requests)->where('method', 'post')->where('path', 'v1/payment_intents')->values()->all();
    }

    /**
     * @return array{string, int, array<string, string>}
     */
    private function paymentMethod(string $id): array
    {
        if (! $this->isPaymentMethodReadable) {
            return $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->response(['id' => $id, 'object' => 'payment_method', 'customer' => 'cus_wallet', 'card' => ['brand' => 'visa', 'last4' => '4242']]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function createdIntent(array $params): array
    {
        $intentNumber = count($this->paymentIntentRequests());
        $intent = ['id' => "pi_auto_{$intentNumber}", 'object' => 'payment_intent', 'amount' => data_get($params, 'amount'), 'currency' => data_get($params, 'currency'), 'customer' => data_get($params, 'customer'), 'payment_method' => data_get($params, 'payment_method'), 'metadata' => data_get($params, 'metadata')];

        $this->createdIntents[$intent['id']] = $intent;

        if (filled($this->whileCreating)) {
            ($this->whileCreating)([...$intent, 'status' => 'succeeded']);
        }

        return match ($this->outcome) {
            'succeeded' => $this->response([...$intent, 'status' => 'succeeded']),
            'requires_action' => $this->response([...$intent, 'status' => 'requires_action']),
            'processing' => $this->response([...$intent, 'status' => 'processing']),
            'declined' => $this->response(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.', 'payment_intent' => [...$intent, 'status' => 'requires_payment_method']]], Response::HTTP_PAYMENT_REQUIRED),
            'declined_without_intent' => $this->response(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.']], Response::HTTP_PAYMENT_REQUIRED),
            'detached' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method', 'message' => 'No such PaymentMethod']], Response::HTTP_BAD_REQUEST),
            'detached_with_intent' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method', 'message' => 'No such PaymentMethod', 'payment_intent' => [...$intent, 'status' => 'requires_payment_method']]], Response::HTTP_BAD_REQUEST),
            'customer_gone' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'customer', 'message' => 'No such customer']], Response::HTTP_BAD_REQUEST),
            'other_missing' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'mandate', 'message' => 'No such mandate']], Response::HTTP_BAD_REQUEST),
            'rate_limited' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'lock_timeout', 'message' => 'Too many requests']], Response::HTTP_TOO_MANY_REQUESTS),
            'down' => $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function createdInvoice(array $params, string $idempotencyKey): array
    {
        if (filled(data_get($this->invoiceReplays, $idempotencyKey))) {
            return $this->response($this->invoiceReplays[$idempotencyKey]);
        }

        $invoiceNumber = count($this->invoices) + 1;
        $id = "in_auto_{$invoiceNumber}";
        $this->invoices[$id] = ['id' => $id, 'object' => 'invoice', 'status' => 'draft', 'customer' => data_get($params, 'customer'), 'currency' => data_get($params, 'currency'), 'collection_method' => data_get($params, 'collection_method'), 'metadata' => data_get($params, 'metadata')];

        return $this->response($this->invoiceReplays[$idempotencyKey] = $this->invoices[$id]);
    }

    /**
     * @return array{string, int, array<string, string>}
     */
    private function invoiceAction(string $method, string $id, ?string $action): array
    {
        if (blank(data_get($this->invoices, $id))) {
            return $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'invoice', 'message' => "No such invoice: '{$id}'"]], Response::HTTP_NOT_FOUND);
        }

        if ($method === 'get' && blank($action)) {
            return $this->response($this->invoices[$id]);
        }

        $this->invoices[$id]['status'] = match ($action) {
            'finalize' => 'open',
            'attach_payment' => 'paid',
        };

        return $this->response($this->invoices[$id]);
    }

    /**
     * @return array{string, int, array<string, string>}
     */
    private function retrievedIntent(string $id): array
    {
        return match ($this->retrievedIntentStatus) {
            'missing' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'intent', 'message' => 'No such payment_intent']], Response::HTTP_NOT_FOUND),
            'rate_limited' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'rate_limit', 'message' => 'Too many requests']], Response::HTTP_TOO_MANY_REQUESTS),
            'unreadable' => $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR),
            'succeeded', 'processing', 'canceled', 'requires_payment_method', 'requires_action' => $this->response([
                'id' => $id,
                'object' => 'payment_intent',
                'amount' => 15000,
                'currency' => 'usd',
                'customer' => 'cus_wallet',
                'payment_method' => 'pm_saved_card',
                'metadata' => $this->retrievedIntentMetadata,
                ...data_get($this->createdIntents, $id, []),
                'status' => $this->retrievedIntentStatus,
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{string, int, array<string, string>}
     */
    private function response(array $body, int $status = Response::HTTP_OK): array
    {
        return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
    }
}
