<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum XInboxEvent: string
{
    case Enabled = 'x_inbox.enabled';
    case Disabled = 'x_inbox.disabled';
}
