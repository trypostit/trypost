<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;
use Laravel\Cashier\Cashier;

/**
 * @mixin Invoice
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array{id: string, date: string, kind: string, description: string, number: ?string, total: string, refunded: bool, invoice_url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->paid_at->toIso8601String(),
            'kind' => $this->kind->value,
            'description' => $this->description(),
            'number' => $this->number,
            'total' => Cashier::formatAmount($this->amount_paid, $this->currency->value, App::currentLocale()),
            'refunded' => filled($this->refunded_at),
            'invoice_url' => route('app.billing.invoices.show', $this->resource),
        ];
    }

    private function description(): string
    {
        if ($this->kind === Kind::Wallet) {
            return 'top_up';
        }

        return match ($this->billing_reason) {
            BillingReason::SubscriptionCreate => 'started',
            BillingReason::SubscriptionCycle => 'renewal',
            BillingReason::SubscriptionUpdate => 'plan_change',
            BillingReason::AutomaticPendingInvoiceItemInvoice,
            BillingReason::Manual,
            BillingReason::QuoteAccept,
            BillingReason::Subscription,
            BillingReason::SubscriptionThreshold,
            BillingReason::Upcoming,
            null => 'subscription',
        };
    }
}
