<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use App\Dto\Inbox\SentMessage;
use App\Models\InboxConversation;
use App\Models\SocialAccount;

/**
 * A direct message driver whose sends cost nothing, so DeliveryAttempt follows them over HTTP.
 */
interface SendsDirectMessages extends DirectMessageDriver
{
    public function sendDirectMessage(SocialAccount $account, InboxConversation $conversation, string $text): SentMessage;
}
