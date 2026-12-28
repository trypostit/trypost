<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\SocialAccount\Platform;

final readonly class MessageLimit
{
    public function __construct(
        public int $max,
        public ReplyLengthUnit $unit,
    ) {}

    public function measure(string $text): int
    {
        return $this->unit->measure($text);
    }

    public function fits(string $text): bool
    {
        return $this->measure($text) <= $this->max;
    }

    public function replyTooLongMessage(): string
    {
        return match ($this->unit) {
            ReplyLengthUnit::Characters => __('inbox.errors.reply_too_long', ['max' => $this->max]),
            ReplyLengthUnit::Bytes => __('inbox.errors.reply_too_long_bytes', ['max' => $this->max]),
        };
    }

    public function directMessageTooLongMessage(Platform $platform): string
    {
        return match ($this->unit) {
            ReplyLengthUnit::Characters => __('inbox.errors.message_too_long', ['max' => $this->max]),
            ReplyLengthUnit::Bytes => __('inbox.errors.message_too_long_for_network', ['network' => $platform->label()]),
        };
    }
}
