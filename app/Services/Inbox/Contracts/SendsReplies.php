<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use App\Dto\Inbox\SentMessage;
use App\Models\InboxMessage;
use App\Models\SocialAccount;

/**
 * An inbox driver whose replies cost nothing, so DeliveryAttempt follows them over HTTP.
 */
interface SendsReplies
{
    public function reply(SocialAccount $account, InboxMessage $parent, string $text): SentMessage;
}
