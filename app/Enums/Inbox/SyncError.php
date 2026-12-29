<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum SyncError: string
{
    case MessagesUnavailable = 'messages_unavailable';
    case PermissionMissing = 'permission_missing';
    case Failing = 'failing';
    case Unfunded = 'unfunded';
}
