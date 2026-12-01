<?php

declare(strict_types=1);

namespace App\Enums\Admin;

enum UserProfileTab: string
{
    case Overview = 'overview';
    case Workspaces = 'workspaces';
    case Posts = 'posts';
    case Integrations = 'integrations';
    case Billing = 'billing';
    case Activity = 'activity';
}
