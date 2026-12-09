<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

enum ChargeOutcome: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case NoResponse = 'no_response';
    case Partial = 'partial';
}
