<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\Invoice\FindHostedInvoiceUrl;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class BillingInvoiceController extends Controller
{
    public function show(Invoice $invoice, FindHostedInvoiceUrl $findHostedInvoiceUrl): RedirectResponse
    {
        $this->authorize('view', $invoice);
        $this->authorize('manageBilling', $invoice->account);

        try {
            $hostedInvoiceUrl = $findHostedInvoiceUrl->execute($invoice);
        } catch (ApiErrorException) {
            return $this->invoiceUnavailable();
        }

        abort_if(blank($hostedInvoiceUrl), Response::HTTP_NOT_FOUND);

        return redirect()->away($hostedInvoiceUrl);
    }

    private function invoiceUnavailable(): RedirectResponse
    {
        return redirect()
            ->route('app.billing.index', ['tab' => 'payments'])
            ->with('flash.error', __('billing.payments.invoice_unavailable'));
    }
}
