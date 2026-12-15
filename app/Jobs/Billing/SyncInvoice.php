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
use Illuminate\Support\Arr;
use Stripe\Exception\RateLimitException;

class SyncInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const int OVERLAP_RETRY_SECONDS = 10;

    /** @var list<int> */
    public array $backoff = [60, 120, 300, 600];

    public int $maxExceptions = 3;

    public int $timeout = 30;

    public function __construct(public string $stripeInvoiceId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->stripeInvoiceId))->releaseAfter(self::OVERLAP_RETRY_SECONDS)->expireAfter(60)];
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

    /**
     * Stripe also answers with a rate limit while another request holds the
     * invoice, as IssueWalletTopUpInvoice does while it issues one. Waiting is
     * not a failure, so it never counts towards the job's exceptions.
     */
    public function handle(): void
    {
        try {
            SyncStripeInvoice::execute($this->stripeInvoiceId);
        } catch (RateLimitException) {
            $this->release(Arr::get($this->backoff, $this->attempts() - 1, Arr::last($this->backoff)));
        }
    }
}
