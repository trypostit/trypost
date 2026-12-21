<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Dto\Billing\PendingChannelCharge;
use App\Enums\Billing\ChannelAllowance;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ReserveChannels
{
    private const int LOCK_SECONDS = 60;

    private const int WAIT_SECONDS = 15;

    public function __construct(private ApplyChannelCount $applyChannelCount) {}

    /**
     * Counting, charging and storing the new channels happen under one lock per
     * account, so two tabs connecting at once can never both pass on one charge.
     * A refused charge stores nothing.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $connect
     * @return TResult
     *
     * @throws ChannelChargeRefused
     */
    public function execute(Account $account, User $user, int $adding, bool $confirmed, Closure $connect): mixed
    {
        return Cache::lock("channel_reservation:{$account->id}", self::LOCK_SECONDS)
            ->block(self::WAIT_SECONDS, function () use ($account, $user, $adding, $confirmed, $connect): mixed {
                $charged = $this->charge($account->fresh(), $user, $adding, $confirmed);

                try {
                    return $connect();
                } catch (Throwable $exception) {
                    if ($charged) {
                        ShrinkChannelQuantity::queueFor($account->id);
                    }

                    throw $exception;
                }
            });
    }

    private function charge(Account $account, User $user, int $adding, bool $confirmed): bool
    {
        $allowance = $account->channelAllowance($adding);

        if ($allowance === ChannelAllowance::Subscribe) {
            throw ChannelChargeRefused::subscribe();
        }

        if (! $allowance->needsConsent()) {
            return false;
        }

        if ($user->cannot('manageBilling', $account)) {
            throw ChannelChargeRefused::ownerMustAdd($account->owner->name);
        }

        if ($account->isPastDue()) {
            throw ChannelChargeRefused::pastDue();
        }

        $channels = $account->billableChannelCount() + $adding;

        if (! $confirmed) {
            throw ChannelChargeRefused::unconfirmed(new PendingChannelCharge($channels, $account->includedChannels(), $allowance === ChannelAllowance::MovePlan));
        }

        $this->applyChannelCount->execute($account, $channels);

        return true;
    }
}
