<?php

declare(strict_types=1);

namespace App\Jobs\PostHog;

use App\Enums\PostHog\WalletEvent;
use App\Models\Account;
use App\Services\PostHogService;
use App\Support\Wallet\Micros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TrackWalletAutoTopUpFailed implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public string $accountId)
    {
        $this->onQueue('posthog');
    }

    public function event(): WalletEvent
    {
        return WalletEvent::AutoTopUpFailed;
    }

    public function handle(PostHogService $postHog): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        $account = Account::query()->with(['plan', 'wallet'])->find($this->accountId);

        if (blank($account) || blank($account->owner_id)) {
            return;
        }

        $postHog->capture(
            (string) $account->owner_id,
            $this->event()->value,
            ['amount_usd' => intdiv((int) $account->wallet?->auto_top_up_amount_micros, Micros::PER_DOLLAR)],
            $account,
        );
    }
}
