<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

/**
 * Why a channel's kind stopped syncing: the network turned the channel's
 * messages off, the channel lost a permission, the sync keeps failing for
 * another reason, or (X) it waits for funds to pay for a read. The inbox
 * never shows the last: the X Inbox switch shows the balance instead.
 */
enum SyncError: string
{
    case MessagesUnavailable = 'messages_unavailable';
    case PermissionMissing = 'permission_missing';
    case Failing = 'failing';
    case Unfunded = 'unfunded';

    public const int FAILING_AFTER_ATTEMPTS = 3;
}
