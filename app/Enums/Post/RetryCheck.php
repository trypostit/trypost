<?php

declare(strict_types=1);

namespace App\Enums\Post;

use App\Support\Social\PublishCheckpoint;

enum RetryCheck: string
{
    case InstagramComment = 'instagram_comment';

    case PinterestPin = 'pinterest_pin';

    case XPost = 'x_post';

    case LinkedInPost = 'linkedin_post';

    case LinkedInComment = 'linkedin_comment';

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function tryFromContext(?array $context): ?self
    {
        if (PublishCheckpoint::instagramCommentIsUnconfirmed($context)) {
            return self::InstagramComment;
        }

        if (PublishCheckpoint::pinterestPinIsUnconfirmed($context)) {
            return self::PinterestPin;
        }

        if (PublishCheckpoint::xPostIsUnconfirmed($context)) {
            return self::XPost;
        }

        if (PublishCheckpoint::linkedInPostIsUnconfirmed($context)) {
            return self::LinkedInPost;
        }

        if (PublishCheckpoint::linkedInCommentIsUnconfirmed($context)) {
            return self::LinkedInComment;
        }

        return null;
    }

    public function messageKey(): string
    {
        return match ($this) {
            self::InstagramComment => 'posts.errors.instagram.comment_unconfirmed',
            self::PinterestPin => 'posts.errors.pinterest.pin_unconfirmed',
            self::XPost => 'posts.errors.x.post_unconfirmed',
            self::LinkedInPost => 'posts.errors.linkedin.post_unconfirmed',
            self::LinkedInComment => 'posts.errors.linkedin.comment_unconfirmed',
        };
    }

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
