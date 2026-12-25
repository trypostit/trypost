<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class SyncChannelQuantity extends Command
{
    protected $signature = 'billing:sync-channel-quantity';

    protected $description = 'Lower each per-channel subscription to the channels connected, and report one billing fewer';

    public function handle(): int
    {
        Account::query()
            ->whereHas('plan', fn (Builder $plan): Builder => $plan->where('bills_extra_channels', true))
            ->with(['subscriptions', 'plan'])
            ->withCount('socialAccounts')
            ->lazyById()
            ->each(fn (Account $account) => $this->sync($account));

        return self::SUCCESS;
    }

    private function sync(Account $account): void
    {
        $billed = $account->subscription(Account::SUBSCRIPTION_NAME)?->quantity;
        $connected = max(1, $account->social_accounts_count);

        if (blank($billed) || $billed === $connected) {
            return;
        }

        if ($billed > $connected) {
            ShrinkChannelQuantity::queueFor($account->id);

            return;
        }

        if ($connected <= $account->includedChannels()) {
            return;
        }

        Log::error('A per-channel subscription bills fewer channels than are connected.', [
            'account_id' => $account->id,
            'billed' => $billed,
            'connected' => $account->social_accounts_count,
        ]);
    }
}
