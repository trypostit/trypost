<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum RetryCheck: string
{
    case InstagramComment = 'instagram_comment';

    case PinterestPin = 'pinterest_pin';

    case XPost = 'x_post';

    case LinkedInPost = 'linkedin_post';

    case LinkedInComment = 'linkedin_comment';

    public function question(): string
    {
        return match ($this) {
            self::InstagramComment => 'Did you check Instagram and confirm the first comment is missing?',
            self::PinterestPin => 'Did you check the board on Pinterest and confirm the Pin is missing?',
            self::XPost => 'Did you check the profile on X and confirm the post is missing?',
            self::LinkedInPost => 'Did you check the profile or Page on LinkedIn and confirm the post is missing?',
            self::LinkedInComment => 'Did you check the post on LinkedIn and confirm its comment is missing?',
        };
    }
}
