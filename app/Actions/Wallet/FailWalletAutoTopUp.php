<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpFailed;
use App\Models\Wallet;
use App\Services\PostHogService;
use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class FailWalletAutoTopUp
{
    /** The decline reaches us twice (the request and its webhook); only the payment still in flight is acted on. */
    public function execute(Wallet $wallet, string $paymentIntentId): void
    {
        $this->fail($wallet, fn (Wallet $locked): bool => $locked->auto_top_up_pending_intent_id === $paymentIntentId);
    }

    /** A decline Stripe answered without naming its payment ends the attempt that sent it. */
    public function forAttempt(Wallet $wallet, int $attempt): void
    {
        $this->fail($wallet, fn (Wallet $locked): bool => blank($locked->auto_top_up_pending_intent_id)
            && $locked->auto_top_up_pending_at?->getTimestamp() === $attempt);
    }

    /**
     * @param  Closure(Wallet): bool  $isInFlight
     */
    private function fail(Wallet $wallet, Closure $isInFlight): void
    {
        $failed = DB::transaction(function () use ($wallet, $isInFlight): ?Wallet {
            $locked = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            if (! $isInFlight($locked)) {
                return null;
            }

            $locked->forceFill([
                'auto_top_up_enabled' => false,
                'auto_top_up_failed_at' => now(),
                'auto_top_up_pending_intent_id' => null,
                'auto_top_up_pending_at' => null,
            ])->save();

            return $locked;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);

        if (blank($failed)) {
            return;
        }

        $owner = $failed->account->owner;

        if (filled($owner)) {
            Mail::to($owner)->send(new WalletAutoTopUpFailed($failed));
        }

        rescue(function () use ($failed): void {
            TrackWalletAutoTopUpFailed::dispatchIf(PostHogService::isEnabled(), (string) $failed->account_id);
        });
    }
}
