<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use App\Actions\Billing\Invoice\SyncStripeInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class SyncInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 30;

    public function __construct(public string $stripeInvoiceId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->stripeInvoiceId))->releaseAfter(10)];
    }

    public function handle(): void
    {
        SyncStripeInvoice::execute($this->stripeInvoiceId);
    }
}
