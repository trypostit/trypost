<?php

declare(strict_types=1);

namespace App\Actions\Billing\Invoice;

use App\Models\Invoice;
use App\Support\Billing\StripeApiError;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

class FindHostedInvoiceUrl
{
    /**
     * @throws ApiErrorException
     */
    public function execute(Invoice $invoice): ?string
    {
        try {
            return Cashier::stripe()->invoices->retrieve($invoice->stripe_id)->hosted_invoice_url;
        } catch (ApiErrorException $exception) {
            if (StripeApiError::isGone($exception)) {
                return null;
            }

            throw $exception;
        }
    }
}
