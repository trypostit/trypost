<?php

declare(strict_types=1);

namespace App\Jobs\PostHog;

use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\WalletOperation;
use App\Models\Account;
use App\Services\PostHogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TrackWalletBalanceBlocked implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public string $accountId, public WalletOperation $operation)
    {
        $this->onQueue('posthog');
    }

    public function event(): WalletEvent
    {
        return WalletEvent::BalanceBlocked;
    }

    public function handle(PostHogService $postHog): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        $account = Account::query()->with('plan')->find($this->accountId);

        if (blank($account) || blank($account->owner_id)) {
            return;
        }

        $postHog->capture(
            (string) $account->owner_id,
            $this->event()->value,
            ['operation' => $this->operation->value],
            $account,
        );
    }
}
