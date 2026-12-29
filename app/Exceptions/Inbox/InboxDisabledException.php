<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\Inbox\DeliveryError;
use RuntimeException;

class InboxDisabledException extends RuntimeException implements HasDeliveryError
{
    public function deliveryError(): DeliveryError
    {
        return DeliveryError::InboxOff;
    }
}
