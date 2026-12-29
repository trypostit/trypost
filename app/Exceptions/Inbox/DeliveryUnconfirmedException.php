<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\Inbox\DeliveryError;
use RuntimeException;

/**
 * X may have posted the message (a timeout, a server error, an answer without
 * an id), so its charge stays and it is never sent again for free.
 */
class DeliveryUnconfirmedException extends RuntimeException implements HasDeliveryError
{
    public function deliveryError(): DeliveryError
    {
        return DeliveryError::Unconfirmed;
    }
}
