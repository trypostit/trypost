<?php

declare(strict_types=1);

namespace App\Enums\Facebook;

enum AiLabelFailure: string
{
    case NotConnected = 'not_connected';
    case TokenExpired = 'token_expired';
    case ProcessingFailed = 'processing_failed';
    case Refused = 'refused';
    case GaveUp = 'gave_up';
}
