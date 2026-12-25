<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum XInboxEvent: string
{
    case Toggled = 'x_inbox.toggled';
}
