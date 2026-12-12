<?php

declare(strict_types=1);

namespace App\Services\Social\Concerns;

use App\Dto\MediaItem;
use App\Models\Post;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

trait PublishesThreads
{
    /**
     * Publishes the root, then each `meta.thread_replies` entry as a reply to
     * the previous segment, with the media of that reply only, checkpointing
     * every live segment so a retry resumes after the last one instead of
     * posting it again. A failure propagates untouched; the job names the live
     * part (ThreadProgress::failureMessage()).
     *
     * @param  callable(): array{id: string, url?: ?string, uri?: string, cid?: string}  $postRoot
     * @param  callable(string, Collection<int, MediaItem>, array<string, mixed>, array<string, mixed>, ?array<string, mixed>, string, int): array{id: string, url?: ?string, uri?: string, cid?: string}  $postReply  the reply's poll (X, Mastodon and Threads), its checkpoint hash and its position in the thread follow the root
     * @param  (callable(array<string, mixed>): void)|null  $afterThread
     * @param  bool  $checkpointsRoot  a post without replies is checkpointed only where a resume must never send its root again
     * @return array{id: string, url: ?string, thread_reply_ids?: list<string>}
     */
    protected function publishThread(Post $post, string $rootHash, callable $postRoot, callable $postReply, ?callable $afterThread = null, bool $checkpointsRoot = false): array
    {
        $replies = ThreadReplies::toPublish($post);
        $posted = ThreadProgress::resumable($post->error_context, Arr::pluck($replies, 'hash'));

        if ($posted === []) {
            $posted[] = self::threadSegment($rootHash, $postRoot());

            if (self::checkpointsRoot($replies, $checkpointsRoot)) {
                ThreadProgress::remember($post, $posted);
            }
        }

        foreach ($replies as $index => $reply) {
            $position = $index + 1;

            if (isset($posted[$position])) {
                continue;
            }

            $posted[] = self::threadSegment(data_get($reply, 'hash'), $postReply(data_get($reply, 'text'), data_get($reply, 'media'), $posted[$position - 1], $posted[0], data_get($reply, 'poll'), data_get($reply, 'hash'), $position));

            ThreadProgress::remember($post, $posted);
        }

        if ($afterThread !== null) {
            $afterThread($posted[0]);
        }

        $root = ['id' => (string) $posted[0]['id'], 'url' => $posted[0]['url'] ?? null];

        if ($replies === []) {
            return $root;
        }

        return [...$root, 'thread_reply_ids' => Arr::pluck(array_slice($posted, 1), 'id')];
    }

    /**
     * @param  list<array<string, mixed>>  $replies
     */
    private static function checkpointsRoot(array $replies, bool $checkpointsRoot): bool
    {
        if (filled($replies)) {
            return true;
        }

        return $checkpointsRoot;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private static function threadSegment(string $hash, array $result): array
    {
        return ['hash' => $hash, ...$result, 'id' => (string) data_get($result, 'id')];
    }
}
