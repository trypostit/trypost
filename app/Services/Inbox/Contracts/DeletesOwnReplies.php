<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use App\Models\SocialAccount;

/**
 * An inbox driver that deletes, on the network, a reply the channel wrote.
 */
interface DeletesOwnReplies
{
    public function deleteReply(SocialAccount $account, string $platformMessageId): void;
}
