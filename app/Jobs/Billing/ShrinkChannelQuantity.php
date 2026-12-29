<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\ReserveChannels;
use App\Models\Account;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ShrinkChannelQuantity implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const int RETRY_SECONDS = 30;

    public const int RETRY_MINUTES = 30;

    public int $uniqueFor = 600;

    public int $maxExceptions = 1;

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

    public function retryUntil(): CarbonInterface
    {
        return now()->addMinutes(self::RETRY_MINUTES);
    }

    public function uniqueId(): string
    {
        return $this->accountId;
    }

    public function handle(ApplyChannelCount $applyChannelCount): void
    {
        $reserved = Cache::lock(ReserveChannels::lockKey($this->accountId), ReserveChannels::LOCK_SECONDS)
            ->get(fn (): bool => $this->shrink($applyChannelCount));

        if ($reserved === false) {
            $this->release(self::RETRY_SECONDS);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('A per-channel subscription still bills channels that were removed.', [
            'account_id' => $this->accountId,
            'error' => $exception->getMessage(),
        ]);
    }

    private function shrink(ApplyChannelCount $applyChannelCount): bool
    {
        $account = Account::find($this->accountId);

        if (! $account?->billsPerChannel()) {
            return true;
        }

        $quantity = $account->subscription(Account::SUBSCRIPTION_NAME)?->quantity;
        $channels = $account->billableChannelCount();

        if (blank($quantity) || $channels >= $quantity) {
            return true;
        }

        $applyChannelCount->execute($account, $channels);

        return true;
    }
}
