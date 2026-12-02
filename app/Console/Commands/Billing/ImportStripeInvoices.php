<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\Invoice\ConvertInvoiceToUsd;
use App\Actions\Billing\Invoice\SyncStripeInvoice;
use App\Enums\Billing\Currency;
use App\Models\Invoice;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;
use Throwable;

class ImportStripeInvoices extends Command
{
    protected $signature = 'billing:import-invoices';

    protected $description = 'Copy every Stripe invoice into invoices; safe to run again';

    public function handle(): int
    {
        $stripeInvoices = Cashier::stripe()->invoices->all(['limit' => 100, 'expand' => ['data.payments']]);

        $imported = 0;
        $failed = 0;

        foreach ($stripeInvoices->autoPagingIterator() as $stripeInvoice) {
            try {
                SyncStripeInvoice::fromStripe($stripeInvoice->toArray());
                $imported++;
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Could not import {$stripeInvoice->id}: {$exception->getMessage()}");
                $failed++;
            }
        }

        Invoice::query()
            ->where('currency', '!=', Currency::Usd->value)
            ->lazyById()
            ->each(function (Invoice $invoice): void {
                ConvertInvoiceToUsd::execute($invoice);
                $invoice->save();
            });

        $this->info("Imported {$imported} invoices.");

        if ($failed > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
