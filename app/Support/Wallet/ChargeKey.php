<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Models\Post;

final class ChargeKey
{
    public const string LOST_DISPUTE_PREFIX = 'card-dispute:';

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

    public static function forCardRefund(string $paymentIntentId, int $refundedTopUpCents): string
    {
        return "card-refund:{$paymentIntentId}:{$refundedTopUpCents}";
    }

    public static function forUndoneCardRefund(string $refundId): string
    {
        return "card-refund-undone:{$refundId}";
    }

    public static function forLostDispute(string $disputeId): string
    {
        $prefix = self::LOST_DISPUTE_PREFIX;

        return "{$prefix}{$disputeId}";
    }
}
