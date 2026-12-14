<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\Invoice\FindHostedInvoiceUrl;
use App\Models\Invoice;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\RedirectResponse;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class BillingInvoiceController extends Controller
{
    public function show(Invoice $invoice, FindHostedInvoiceUrl $findHostedInvoiceUrl): RedirectResponse
    {
        $this->authorize('view', $invoice);

        try {
            $hostedInvoiceUrl = $findHostedInvoiceUrl->execute($invoice);
        } catch (ApiErrorException) {
            return redirect()
                ->to(WalletBilling::paymentsTabUrl())
                ->with('flash.error', __('billing.payments.invoice_unavailable'));
        }

        abort_if(blank($hostedInvoiceUrl), Response::HTTP_NOT_FOUND);

        return redirect()->away($hostedInvoiceUrl);
    }
}
