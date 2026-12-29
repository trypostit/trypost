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

    public static function lockKey(string $accountId): string
    {
        return "channel_reservation:{$accountId}";
    }

    public function __construct(private ApplyChannelCount $applyChannelCount) {}

    /**
     * Counting, charging and storing the new channels happen under one lock per
     * account, so two tabs connecting at once can never both pass on one charge.
     * A refused charge stores nothing.
     *
     * @template TResult
     *
     * @param  Closure(): int  $countAdding
     * @param  Closure(): TResult  $connect
     * @return TResult
     *
     * @throws ChannelChargeRefused
     */
    public function execute(Account $account, User $user, Closure $countAdding, bool $confirmed, Closure $connect): mixed
    {
        return $this->reserved($account, $connect, function (Account $account) use ($user, $countAdding, $confirmed): bool {
            $adding = $countAdding();

            $this->refuseUnlessAllowed($account, $user, $adding, $confirmed);

            return $this->charge($account, $adding);
        });
    }

    /**
     * Before a Telegram code is issued: refuses what the code could never
     * link, and moves a legacy plan the owner confirmed on the channels it
     * already has. The new channel is charged when the code links it.
     *
     * @throws ChannelChargeRefused
     */
    public function beforeLaterLink(Account $account, User $user, int $adding, bool $confirmed): void
    {
        $this->reserved($account, fn (): null => null, function (Account $account) use ($user, $adding, $confirmed): bool {
            $allowance = $this->refuseUnlessAllowed($account, $user, $adding, $confirmed);

            if ($allowance === ChannelAllowance::MovePlan) {
                $this->applyChannelCount->movePlan($account);
            }

            return false;
        });
    }

    /**
     * For a channel linked without its user at hand (a Telegram code posted
     * later): a channel the plan bills is charged, but a legacy plan is never
     * moved without the owner.
     *
     * @template TResult
     *
     * @param  Closure(): int  $countAdding
     * @param  Closure(): TResult  $connect
     * @return TResult
     *
     * @throws ChannelChargeRefused
     */
    public function withoutUser(Account $account, Closure $countAdding, Closure $connect): mixed
    {
        return $this->reserved($account, $connect, function (Account $account) use ($countAdding): bool {
            $adding = $countAdding();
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
        $charging = false;

        try {
            $connected = Cache::lock(self::lockKey($account->id), self::LOCK_SECONDS)
                ->block(self::WAIT_SECONDS, function () use ($account, $connect, $charge, &$charged, &$charging): mixed {
                    $charging = true;
                    $charged = $charge($account->fresh());
                    $charging = false;

                    return $connect();
                });
        } catch (Throwable $exception) {
            if ($charged || $this->mayHaveCharged($charging, $exception)) {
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
     * A charge Stripe stopped answering midway may already have raised the
     * quantity; one it refused never did.
     */
    private function mayHaveCharged(bool $charging, Throwable $exception): bool
    {
        if (! $charging) {
            return false;
        }

        return ! $exception instanceof ChannelChargeRefused;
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

        if ($user->cannot('changeChannelBilling', $account)) {
            throw ChannelChargeRefused::ownerMustMove($account->owner->name);
        }

        if (! $confirmed) {
            throw ChannelChargeRefused::unconfirmed(new PendingChannelCharge($account->billableChannelCount() + $adding));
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
