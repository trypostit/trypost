<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use App\Actions\Billing\ApplyChannelCount;
use App\Models\Account;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ShrinkChannelQuantity implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public string $accountId)
    {
        $this->afterCommit();
    }

    public static function queueFor(?string $accountId): void
    {
        if (blank($accountId) || config('trypost.self_hosted')) {
            return;
        }

        self::dispatch($accountId);
    }

    public function uniqueId(): string
    {
        return $this->accountId;
    }

    public function handle(ApplyChannelCount $applyChannelCount): void
    {
        $account = Account::find($this->accountId);

        if (! $account?->plan?->bills_extra_channels) {
            return;
        }

        $quantity = $account->subscription(Account::SUBSCRIPTION_NAME)?->quantity;
        $channels = $account->billableChannelCount();

        if (blank($quantity) || $channels >= $quantity) {
            return;
        }

        $applyChannelCount->execute($account, $channels);
    }
}
