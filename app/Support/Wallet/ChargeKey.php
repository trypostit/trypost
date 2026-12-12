<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Models\Post;

final class ChargeKey
{
    public static function forXCreate(Post $post, int $segment, string $hash, ?string $parentId): string
    {
        if (blank($parentId)) {
            return "x-post:{$post->id}:{$segment}:{$hash}";
        }

        return "x-post:{$post->id}:{$segment}:{$hash}:{$parentId}";
    }

    public static function forXReconciled(Post $post, int $segment): string
    {
        return "x-post-reconciled:{$post->id}:{$segment}";
    }
}
