<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

enum XBilledResourceType: string
{
    case Post = 'post';
    case DmEvent = 'dm_event';
}
