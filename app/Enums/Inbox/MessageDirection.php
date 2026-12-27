<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

use App\Models\SocialAccount;

enum MessageDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';

    public static function fromAuthor(string $authorId, SocialAccount $account): self
    {
        return self::fromSentByChannel(filled($authorId) && $authorId === (string) $account->platform_user_id);
    }

    public static function fromSentByChannel(bool $isSentByChannel): self
    {
        if ($isSentByChannel) {
            return self::Outbound;
        }

        return self::Inbound;
    }
}
