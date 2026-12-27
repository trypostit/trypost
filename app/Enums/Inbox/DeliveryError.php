<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Enums\SocialAccount\Platform;

enum DeliveryError: string
{
    case ReplyFailed = 'reply_failed';
    case WindowClosed = 'delivery_window_closed';
    case MessagesUnavailable = 'delivery_messages_unavailable';
    case Unconfirmed = 'delivery_unconfirmed';
    case ReplyNotAllowed = 'delivery_reply_not_allowed';
    case InsufficientBalance = 'delivery_insufficient_balance';
    case InboxOff = 'delivery_inbox_off';

    public function message(?Platform $platform): string
    {
        return __("inbox.errors.{$this->value}", ['network' => $platform?->label()]);
    }
}
