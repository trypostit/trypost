<?php

declare(strict_types=1);

namespace App\Actions\Billing\Invoice;

use App\Models\Invoice;
use Laravel\Cashier\Cashier;
use Stripe\ErrorObject;
use Stripe\Exception\ApiErrorException;

class FindHostedInvoiceUrl
{
    /**
     * @throws ApiErrorException
     */
    public function execute(Invoice $invoice): ?string
    {
        try {
            $hostedInvoiceUrl = Cashier::stripe()->invoices->retrieve($invoice->stripe_id)->hosted_invoice_url;
        } catch (ApiErrorException $exception) {
            if ($exception->getStripeCode() === ErrorObject::CODE_RESOURCE_MISSING) {
                return null;
            }

            throw $exception;
        }

        if (blank($hostedInvoiceUrl)) {
            return null;
        }

        return $hostedInvoiceUrl;
    }
}
