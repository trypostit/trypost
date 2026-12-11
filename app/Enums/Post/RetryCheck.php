<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum RetryCheck: string
{
    case InstagramComment = 'instagram_comment';

    case PinterestPin = 'pinterest_pin';

    public function question(): string
    {
        return match ($this) {
            self::InstagramComment => 'Did you check Instagram and confirm the first comment is missing?',
            self::PinterestPin => 'Did you check the board on Pinterest and confirm the Pin is missing?',
        };
    }
}
