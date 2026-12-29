<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

enum XBilledResourceType: string
{
    case Post = 'post';
    case DirectMessageEvent = 'dm_event';

    public function readOperation(): Operation
    {
        return match ($this) {
            self::Post => Operation::XPostRead,
            self::DirectMessageEvent => Operation::XDirectMessageEventRead,
        };
    }
}
