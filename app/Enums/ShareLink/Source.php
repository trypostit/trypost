<?php

declare(strict_types=1);

namespace App\Enums\ShareLink;

enum Source: string
{
    case Web = 'web';
    case Api = 'api';
    case Mcp = 'mcp';
}
