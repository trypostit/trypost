<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Services\Inbox\InboxDrivers;

class XInboxUnfunded
{
    public function __construct(private InboxDrivers $drivers) {}

    public function execute(SocialAccount $account): bool
    {
        if (! $account->billsXReads()) {
            return false;
        }

        $wallet = $account->workspace->account->wallet;

        return collect($this->drivers->enabledKinds($account))
            ->contains(fn (ConversationKind $kind): bool => ! $wallet->covers(XInboxDriver::readOperation($kind), XInboxDriver::pollReadQuantity($kind)));
    }
}
