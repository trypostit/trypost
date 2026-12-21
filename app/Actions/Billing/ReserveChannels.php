<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\ChannelAllowance;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\User;

class ReserveChannels
{
    public function __construct(private ApplyChannelCount $applyChannelCount) {}

    /**
     * Runs before new channels are stored: a channel that changes the price is
     * charged first, so a refusal leaves nothing connected.
     *
     * @throws ChannelChargeRefused
     */
    public function execute(Account $account, User $user, int $adding, bool $confirmed): void
    {
        $allowance = $account->channelAllowance($adding);

        if ($allowance === ChannelAllowance::Subscribe) {
            throw ChannelChargeRefused::subscribe();
        }

        if (! $allowance->needsConsent()) {
            return;
        }

        if ($user->cannot('manageBilling', $account)) {
            throw ChannelChargeRefused::ownerMustAdd($account->owner->name);
        }

        if ($account->isPastDue()) {
            throw ChannelChargeRefused::pastDue();
        }

        if (! $confirmed) {
            throw ChannelChargeRefused::unconfirmed();
        }

        $this->applyChannelCount->execute($account, $account->billableChannelCount() + $adding);
    }
}
