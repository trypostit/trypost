<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Dto\Billing\PendingChannelCharge;
use App\Enums\Billing\ChannelAllowance;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ReserveChannels
{
    public const int LOCK_SECONDS = 60;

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
        return $this->reserved($account, $connect, function (Account $account) use ($user, $adding, $confirmed): bool {
            $this->refuseUnlessAllowed($account, $user, $adding, $confirmed);

            return $this->charge($account, $adding);
        });
    }

    /**
     * Before a Telegram code is issued: refuses what the code could never
     * link, and moves a legacy plan the owner confirmed. The channel itself is
     * charged when the code links it.
     *
     * @throws ChannelChargeRefused
     */
    public function beforeLaterLink(Account $account, User $user, int $adding, bool $confirmed): void
    {
        $this->reserved($account, fn (): null => null, function (Account $account) use ($user, $adding, $confirmed): bool {
            $allowance = $this->refuseUnlessAllowed($account, $user, $adding, $confirmed);

            if ($allowance !== ChannelAllowance::MovePlan) {
                return false;
            }

            return $this->charge($account, $adding);
        });
    }

    /**
     * For a channel linked without its user at hand (a Telegram code posted
     * later): a channel the plan bills is charged, but a legacy plan is never
     * moved without the owner.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $connect
     * @return TResult
     *
     * @throws ChannelChargeRefused
     */
    public function withoutUser(Account $account, int $adding, Closure $connect): mixed
    {
        return $this->reserved($account, $connect, function (Account $account) use ($adding): bool {
            $allowance = $account->channelAllowance($adding);

            if ($allowance->coversWithoutCharge()) {
                return false;
            }

            if ($allowance !== ChannelAllowance::Charge) {
                throw ChannelChargeRefused::notCovered();
            }

            if ($account->isPastDue()) {
                throw ChannelChargeRefused::pastDue();
            }

            return $this->charge($account, $adding);
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $connect
     * @param  Closure(Account): bool  $charge
     * @return TResult
     */
    private function reserved(Account $account, Closure $connect, Closure $charge): mixed
    {
        $charged = false;

        try {
            $connected = Cache::lock("channel_reservation:{$account->id}", self::LOCK_SECONDS)
                ->block(self::WAIT_SECONDS, function () use ($account, $connect, $charge, &$charged): mixed {
                    $charged = $charge($account->fresh());

                    return $connect();
                });
        } catch (Throwable $exception) {
            if ($charged) {
                ShrinkChannelQuantity::queueFor($account->id);
            }

            throw $exception;
        }

        if ($charged && blank($connected)) {
            ShrinkChannelQuantity::queueFor($account->id);
        }

        return $connected;
    }

    /**
     * @throws ChannelChargeRefused
     */
    private function refuseUnlessAllowed(Account $account, User $user, int $adding, bool $confirmed): ChannelAllowance
    {
        $allowance = $account->channelAllowance($adding);

        if ($allowance === ChannelAllowance::Subscribe) {
            throw ChannelChargeRefused::subscribe();
        }

        if ($allowance->coversWithoutCharge()) {
            return $allowance;
        }

        if (Impersonation::isActive()) {
            throw ChannelChargeRefused::ownerMustAdd($account->owner->name);
        }

        if ($account->isPastDue()) {
            throw ChannelChargeRefused::pastDue();
        }

        if (! $allowance->needsConsent()) {
            return $allowance;
        }

        if ($user->cannot('manageBilling', $account)) {
            throw ChannelChargeRefused::ownerMustMove($account->owner->name);
        }

        if (! $confirmed) {
            throw ChannelChargeRefused::unconfirmed(new PendingChannelCharge($account->billableChannelCount() + $adding, $account->includedChannels()));
        }

        return $allowance;
    }

    private function charge(Account $account, int $adding): bool
    {
        if ($account->channelAllowance($adding)->coversWithoutCharge()) {
            return false;
        }

        $this->applyChannelCount->execute($account, $account->billableChannelCount() + $adding);

        return true;
    }
}
