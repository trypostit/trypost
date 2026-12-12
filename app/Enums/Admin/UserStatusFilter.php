<?php

declare(strict_types=1);

namespace App\Enums\Admin;

enum UserStatusFilter: string
{
    case All = 'all';
    case Active = 'active';
    case Blocked = 'blocked';
}
