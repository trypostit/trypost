<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Cashier\Cashier;
use Symfony\Component\HttpFoundation\Response;

class BillingInvoiceController extends Controller
{
    public function show(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->isAccountOwner(), Response::HTTP_FORBIDDEN);
        abort_unless($invoice->account_id === $request->user()->account_id, Response::HTTP_NOT_FOUND);

        $hostedInvoiceUrl = Cashier::stripe()->invoices->retrieve($invoice->stripe_id)->hosted_invoice_url;

        abort_if(blank($hostedInvoiceUrl), Response::HTTP_NOT_FOUND);

        return redirect()->away($hostedInvoiceUrl);
    }
}
