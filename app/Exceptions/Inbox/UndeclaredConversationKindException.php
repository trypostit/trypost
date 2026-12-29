<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\Inbox\ConversationKind;
use LogicException;

/**
 * A driver was asked to poll a kind its conversationKinds() does not declare.
 */
final class UndeclaredConversationKindException extends LogicException
{
    public static function for(string $driver, ConversationKind $kind): self
    {
        return new self("{$driver} does not read {$kind->value} conversations.");
    }
}
