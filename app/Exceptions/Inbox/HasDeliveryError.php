<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\Inbox\DeliveryError;

interface HasDeliveryError
{
    public function deliveryError(): DeliveryError;
}
