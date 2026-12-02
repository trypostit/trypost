<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use App\Actions\Billing\Invoice\SyncStripeInvoice;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class SyncInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $backoff = 60;

    public int $maxExceptions = 3;

    public int $timeout = 30;

    public function __construct(public string $stripeInvoiceId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->stripeInvoiceId))->releaseAfter(10)->expireAfter(60)];
    }

    /**
     * Several events of one invoice arrive within seconds and wait on each
     * other's lock; every wait counts as an attempt, so the job is bounded by
     * time and by its exceptions instead of tries. The time counts from
     * dispatch, so it leaves room for a queue that falls behind.
     */
    public function retryUntil(): CarbonInterface
    {
        return now()->addHours(6);
    }

    public function handle(): void
    {
        SyncStripeInvoice::execute($this->stripeInvoiceId);
    }
}
