<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum ReplyLengthUnit: string
{
    case Characters = 'characters';
    case Bytes = 'bytes';

    public function measure(string $text): int
    {
        return match ($this) {
            self::Characters => mb_strlen($text),
            self::Bytes => strlen($text),
        };
    }
}
