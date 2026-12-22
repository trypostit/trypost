<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Support\Social\ThreadProgress;

final class BalanceBlock
{
    public static function stoppedBeforeSending(Post $post): bool
    {
        if (ErrorCategory::tryFromContext($post->error_context) !== ErrorCategory::InsufficientBalance) {
            return false;
        }

        return ! ThreadProgress::hasPublishedRoot($post->error_context);
    }
}
