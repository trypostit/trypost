<?php

declare(strict_types=1);

namespace App\Enums\ShareLink;

enum Status: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
