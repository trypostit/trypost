<?php

declare(strict_types=1);

namespace App\Enums\Inbox\Meta;

use App\Dto\Inbox\MessageLimit;
use App\Enums\Inbox\ReplyLengthUnit;

enum MessagingPlatform: string
{
    case Instagram = 'instagram';
    case Messenger = 'messenger';

    private const int INSTAGRAM_TEXT_BYTES = 1000;

    private const int MESSENGER_TEXT_CHARACTERS = 2000;

    public function textLimit(): MessageLimit
    {
        return match ($this) {
            self::Instagram => new MessageLimit(self::INSTAGRAM_TEXT_BYTES, ReplyLengthUnit::Bytes),
            self::Messenger => new MessageLimit(self::MESSENGER_TEXT_CHARACTERS, ReplyLengthUnit::Characters),
        };
    }

    public function profileFields(): string
    {
        return match ($this) {
            self::Instagram => 'name,username,profile_pic',
            self::Messenger => 'name,profile_pic',
        };
    }

    /**
     * Graph refuses the whole Messenger message read (#230, asking for
     * instagram_manage_messages) when it asks for `reactions`, which only an
     * Instagram message has; Messenger reactions arrive by webhook.
     */
    public function readsReactions(): bool
    {
        return match ($this) {
            self::Instagram => true,
            self::Messenger => false,
        };
    }
}
