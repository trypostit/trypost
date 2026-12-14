<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\IssueWalletTopUpInvoice as IssueWalletTopUpInvoiceAction;
use App\Models\Account;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IssueWalletTopUpInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Account $account, public string $paymentIntentId)
    {
        $this->onQueue('wallet');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(IssueWalletTopUpInvoiceAction $issueInvoice): void
    {
        $issueInvoice->execute($this->account, $this->paymentIntentId);
    }
}
