<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\Inbox\DeliveryError;
use RuntimeException;

/**
 * X takes an API reply only to a post that mentions the account or is in one
 * of its threads.
 */
class ReplyNotAllowedException extends RuntimeException implements HasDeliveryError
{
    public function deliveryError(): DeliveryError
    {
        return DeliveryError::ReplyNotAllowed;
    }
}
