<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Models\SocialAccount;

enum MessageDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';

    public static function of(string $authorId, SocialAccount $account): self
    {
        return self::sentByChannel(filled($authorId) && $authorId === (string) $account->platform_user_id);
    }

    public static function sentByChannel(bool $sentByChannel): self
    {
        if ($sentByChannel) {
            return self::Outbound;
        }

        return self::Inbound;
    }
}
