<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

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
     * @return array{id: string, date: string, kind: string, total: string, invoice_url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->paid_at->toIso8601String(),
            'kind' => $this->kind->value,
            'total' => Cashier::formatAmount($this->amount_paid, $this->currency->value, App::currentLocale()),
            'invoice_url' => route('app.billing.invoices.show', $this->resource),
        ];
    }
}
