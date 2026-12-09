<?php

declare(strict_types=1);

namespace App\Jobs\PostHog;

use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Services\PostHogService;
use App\Support\Wallet\Micros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TrackWalletToppedUp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public string $userId,
        public string $accountId,
        public int $amountMicros,
        public WalletTransactionType $type,
    ) {
        $this->onQueue('posthog');
    }

    public function event(): WalletEvent
    {
        return WalletEvent::ToppedUp;
    }

    public function handle(PostHogService $postHog): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        $account = Account::query()->with('plan')->find($this->accountId);

        if (blank($account)) {
            return;
        }

        $postHog->capture(
            $this->userId,
            $this->event()->value,
            [
                'amount_usd' => intdiv($this->amountMicros, Micros::PER_DOLLAR),
                'type' => $this->type->value,
            ],
            $account,
        );
    }
}
