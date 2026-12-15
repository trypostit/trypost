<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Illuminate\Support\Arr;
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

    /** The customer's credit on Stripe, which it takes off any invoice. */
    public int $customerCreditMinorUnits = 0;

    /** @var array<string, int> */
    public array $refusals = [];

    /** @var array<string, int> */
    public array $lostResponses = [];

    /** @var array<string, array<string, mixed>> */
    private array $replays = [];

    /** @var array<string, array<string, mixed>> */
    private array $createdIntents = [];

    /** @var list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}> */
    public array $requests = [];

    /** @var list<array{params: array<string, mixed>, idempotency_key: ?string, invoice: ?string}> */
    private array $chargeRequests = [];

    public function __construct(public string $outcome, public ?Closure $whileCharging) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $segments = Uri::of($absUrl)->pathSegments();
        $idempotencyKey = transform(
            collect($headers)->first(fn (string $header): bool => Str::startsWith($header, 'Idempotency-Key: ')),
            fn (string $header): string => Str::after($header, 'Idempotency-Key: '),
        );
        $this->requests[] = ['method' => $method, 'path' => $segments->implode('/'), 'params' => $params, 'idempotency_key' => $idempotencyKey];
        $step = $this->step($method, $segments->skip(1)->values()->all());

        if ($this->takeFailure($this->refusals, $step)) {
            return $this->error('rate_limited');
        }

        $response = $this->respond($step, (string) $segments->get(2), $params, $idempotencyKey);

        if ($this->takeFailure($this->lostResponses, $step)) {
            return $this->error('down');
        }

        return $response;
    }

    /**
     * Every time the card was asked for the top-up, through its invoice or without one.
     *
     * @return list<array{params: array<string, mixed>, idempotency_key: ?string, invoice: ?string}>
     */
    public function chargeRequests(): array
    {
        return $this->chargeRequests;
    }

    /**
     * @return array<string, mixed>
     */
    public function paidIntent(string $id): array
    {
        return [...$this->createdIntents[$id], 'status' => 'succeeded'];
    }

    /**
     * @param  list<string>  $path
     */
    private function step(string $method, array $path): string
    {
        $resource = $path[0];
        $action = data_get($path, 2);

        return match (true) {
            $resource === 'payment_methods' => 'payment_method.read',
            $resource === 'invoiceitems' => 'item.create',
            filled($action) => "{$resource}.{$action}",
            $method === 'get' => "{$resource}.read",
            $method === 'delete' => "{$resource}.delete",
            count($path) === 1 => "{$resource}.create",
            default => "{$resource}.update",
        };
    }

    /**
     * @param  array<string, int>  $failures
     */
    private function takeFailure(array &$failures, string $step): bool
    {
        if (data_get($failures, [$step], 0) === 0) {
            return false;
        }

        $failures[$step]--;

        return true;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function respond(string $step, string $id, array $params, ?string $idempotencyKey): array
    {
        return match ($step) {
            'payment_method.read' => $this->paymentMethod($id),
            'payment_intents.create' => $this->chargedDirectly($params, $idempotencyKey),
            'payment_intents.read' => $this->retrievedIntent($id),
            'payment_intents.update' => $this->updatedIntent($id, $params),
            'invoices.create' => $this->createdInvoice($params, (string) $idempotencyKey),
            'item.create' => $this->createdItem($params, (string) $idempotencyKey),
            'invoices.read', 'invoices.finalize', 'invoices.pay', 'invoices.void', 'invoices.delete' => $this->invoiceAction($step, $id, $params),
            default => throw new LogicException("Unexpected Stripe request: {$step}"),
        };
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
    private function chargedDirectly(array $params, ?string $idempotencyKey): array
    {
        $this->chargeRequests[] = ['params' => $params, 'idempotency_key' => $idempotencyKey, 'invoice' => null];

        if (filled(data_get($this->replays, [$idempotencyKey]))) {
            return $this->response($this->replays[$idempotencyKey]);
        }

        $intent = $this->newIntent($params);
        $response = $this->charge($intent);

        if ($response[1] === Response::HTTP_OK) {
            $this->replays[$idempotencyKey] = [...$intent, 'status' => 'succeeded'];
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array{string, int, array<string, string>}
     */
    private function charge(array $intent): array
    {
        if (filled($this->whileCharging)) {
            ($this->whileCharging)([...$intent, 'status' => 'succeeded']);
        }

        if ($this->outcome === 'succeeded') {
            return $this->response([...$intent, 'status' => 'succeeded']);
        }

        return $this->error($this->outcome, $intent);
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array{string, int, array<string, string>}
     */
    private function error(string $outcome, array $intent = []): array
    {
        return match ($outcome) {
            'declined' => $this->response(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.', 'payment_intent' => [...$intent, 'status' => 'requires_payment_method']]], Response::HTTP_PAYMENT_REQUIRED),
            'requires_action' => $this->response(['error' => ['type' => 'card_error', 'code' => 'invoice_payment_intent_requires_action', 'message' => 'The invoice payment requires additional action.']], Response::HTTP_PAYMENT_REQUIRED),
            'detached' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method', 'message' => 'No such PaymentMethod']], Response::HTTP_BAD_REQUEST),
            'customer_gone' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'customer', 'message' => 'No such customer']], Response::HTTP_BAD_REQUEST),
            'other_missing' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'mandate', 'message' => 'No such mandate']], Response::HTTP_BAD_REQUEST),
            'rate_limited' => $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'lock_timeout', 'message' => 'Too many requests']], Response::HTTP_TOO_MANY_REQUESTS),
            'down' => $this->response(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], Response::HTTP_INTERNAL_SERVER_ERROR),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function newIntent(array $params): array
    {
        $id = 'pi_auto_'.(count($this->createdIntents) + 1);

        return $this->createdIntents[$id] = ['id' => $id, 'object' => 'payment_intent', 'status' => 'requires_payment_method', ...Arr::only($params, ['amount', 'currency', 'customer', 'payment_method', 'metadata'])];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function updatedIntent(string $id, array $params): array
    {
        return $this->response($this->createdIntents[$id] = [...$this->createdIntents[$id], ...$params]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function createdInvoice(array $params, string $idempotencyKey): array
    {
        if ($this->outcome === 'customer_gone') {
            return $this->error('customer_gone');
        }

        if (filled(data_get($this->replays, [$idempotencyKey]))) {
            return $this->response($this->replays[$idempotencyKey]);
        }

        $id = 'in_auto_'.(count($this->invoices) + 1);
        $this->invoices[$id] = ['id' => $id, 'object' => 'invoice', 'status' => 'draft', 'total' => 0, 'amount_due' => 0, 'payments' => ['object' => 'list', 'data' => []], 'created_with' => $idempotencyKey, ...Arr::only($params, ['customer', 'currency', 'metadata'])];

        return $this->response($this->replays[$idempotencyKey] = $this->invoices[$id]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function createdItem(array $params, string $idempotencyKey): array
    {
        if (filled(data_get($this->replays, [$idempotencyKey]))) {
            return $this->response($this->replays[$idempotencyKey]);
        }

        $invoice = &$this->invoices[data_get($params, 'invoice')];
        $invoice['total'] += data_get($params, 'amount');
        $invoice['amount_due'] = max(0, $invoice['total'] - $this->customerCreditMinorUnits);

        return $this->response($this->replays[$idempotencyKey] = ['id' => 'ii_auto', 'object' => 'invoiceitem', ...$params]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function invoiceAction(string $step, string $id, array $params): array
    {
        $status = data_get($this->invoices, "{$id}.status");

        if (blank($status) || $status === 'deleted') {
            return $this->response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'invoice', 'message' => "No such invoice: '{$id}'"]], Response::HTTP_NOT_FOUND);
        }

        if ($step === 'invoices.read') {
            return $this->response($this->invoices[$id]);
        }

        $requiredStatus = match ($step) {
            'invoices.finalize', 'invoices.delete' => 'draft',
            'invoices.pay', 'invoices.void' => 'open',
        };

        if ($status !== $requiredStatus) {
            return $this->response(['error' => ['type' => 'invalid_request_error', 'message' => "Invoice is already {$status}"]], Response::HTTP_BAD_REQUEST);
        }

        return match ($step) {
            'invoices.finalize' => $this->finalizedInvoice($id),
            'invoices.pay' => $this->paidInvoice($id, $params),
            'invoices.void' => $this->invoiceMovedTo($id, 'void'),
            'invoices.delete' => $this->invoiceMovedTo($id, 'deleted'),
        };
    }

    /**
     * @return array{string, int, array<string, string>}
     */
    private function finalizedInvoice(string $id): array
    {
        $invoice = $this->invoices[$id];
        $intent = $this->newIntent(['amount' => $invoice['amount_due'], 'currency' => $invoice['currency'], 'customer' => $invoice['customer'], 'metadata' => []]);
        $this->invoices[$id]['payments'] = ['object' => 'list', 'data' => [['id' => "inpay_{$id}", 'object' => 'invoice_payment', 'payment' => ['type' => 'payment_intent', 'payment_intent' => $intent['id']]]]];

        return $this->invoiceMovedTo($id, 'open');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{string, int, array<string, string>}
     */
    private function paidInvoice(string $id, array $params): array
    {
        $intentId = data_get($this->invoices, "{$id}.payments.data.0.payment.payment_intent");
        $intent = $this->createdIntents[$intentId] = [...$this->createdIntents[$intentId], 'payment_method' => data_get($params, 'payment_method')];
        $this->chargeRequests[] = [
            'params' => [...Arr::only($intent, ['amount', 'currency', 'customer', 'metadata']), ...$params],
            'idempotency_key' => data_get($this->invoices, "{$id}.created_with"),
            'invoice' => $id,
        ];

        $response = $this->charge($intent);

        if ($response[1] !== Response::HTTP_OK) {
            return $response;
        }

        return $this->invoiceMovedTo($id, 'paid');
    }

    /**
     * @return array{string, int, array<string, string>}
     */
    private function invoiceMovedTo(string $id, string $status): array
    {
        $this->invoices[$id]['status'] = $status;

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
