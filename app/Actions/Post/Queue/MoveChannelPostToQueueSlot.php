<?php

declare(strict_types=1);

namespace App\Actions\Post\Queue;

use App\Actions\Post\BuildPublishPageProps;
use App\Actions\Post\UpdatePost;
use App\Enums\Post\Action as PostAction;
use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class MoveChannelPostToQueueSlot
{
    /**
     * Moves a scheduled post of the channel, or one failed for the daily posting limit, onto one of its free posting slots, as a queue post.
     * The write goes through UpdatePost with the acting user, so PostApproval still decides.
     *
     * @return array{post: Post, action: PostAction|null}
     */
    public static function handle(SocialAccount $channel, string $postId, CarbonImmutable $slotAt, User $actor): array
    {
        return ReflowChannelQueue::withLock([$channel->id], function () use ($channel, $postId, $slotAt, $actor): array {
            $channel->refresh();

            $post = Post::query()
                ->where('workspace_id', $channel->workspace_id)
                ->onChannels([$channel->id])
                ->find($postId);

            if (blank($post)) {
                throw self::stale();
            }

            if (! self::accepts($post)) {
                throw self::stale();
            }

            if (! self::isFreeSlot($channel, $post, $slotAt)) {
                throw self::stale();
            }

            return UpdatePost::execute($channel->workspace, $post, [
                'status' => PostStatus::Scheduled->value,
                'queue_slot' => $slotAt->utc()->toIso8601String(),
            ], $actor);
        });
    }

    public static function accepts(Post $post): bool
    {
        if ($post->isFailedForDailyLimit()) {
            return true;
        }

        if (blank($post->social_account_id)) {
            return false;
        }

        return Post::query()->whereKey($post->getKey())->scheduledOn($post->social_account_id, now()->addMinute())->exists();
    }

    /**
     * Whether a posting slot is close enough to take a queued post (BuildPublishPageProps::MAX_QUEUE_DAYS).
     */
    public static function withinQueueWindow(CarbonInterface $slotAt): bool
    {
        return $slotAt->lessThanOrEqualTo(now()->addDays(BuildPublishPageProps::MAX_QUEUE_DAYS));
    }

    private static function stale(): ValidationException
    {
        return ValidationException::withMessages(['slot_at' => __('posts.errors.queue_order_stale')]);
    }

    private static function isFreeSlot(SocialAccount $channel, Post $post, CarbonImmutable $slotAt): bool
    {
        return self::withinQueueWindow($slotAt) && ReflowChannelQueue::isFreeSlot($channel, $slotAt, $post->id);
    }
}
