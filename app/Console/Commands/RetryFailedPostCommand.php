<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\RetryOutcome;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use Illuminate\Console\Command;

/** The retry the admin offers, for an install without the admin (self-hosted). */
class RetryFailedPostCommand extends Command
{
    protected $signature = 'posts:retry
        {post : ID of the failed post to retry}';

    protected $description = 'Retry a failed post, resuming an in-flight remote publish when a checkpoint exists';

    public function handle(RetryFailedPost $retry): int
    {
        $post = Post::query()->with('socialAccount')->find((string) $this->argument('post'));

        if (blank($post)) {
            $this->error('Post not found.');

            return self::FAILURE;
        }

        $blocker = $retry->blocker($post);

        if (filled($blocker)) {
            $this->error($blocker->message());

            return self::FAILURE;
        }

        $this->showSummary($post, $retry->resumesRemotePublish($post));
        $checksNetwork = $retry->needsNetworkConfirmation($post);

        if (! $this->confirm($this->confirmation($post, $checksNetwork))) {
            return $this->declined($checksNetwork);
        }

        $outcome = $retry->execute($post, confirmedMissingOnNetwork: $checksNetwork);

        if ($outcome === RetryOutcome::Queued) {
            $this->info($outcome->message());

            return self::SUCCESS;
        }

        $this->error($outcome->message());

        return self::FAILURE;
    }

    private function showSummary(Post $post, bool $resumes): void
    {
        $this->table(
            ['Post ID', 'Platform', 'Account', 'Last error', 'Mode'],
            [[$post->id, $post->platform?->value, $post->display_username ?? '—', $post->error_message ?? '—', $this->mode($resumes)]],
        );
    }

    private function mode(bool $resumes): string
    {
        if ($resumes) {
            return 'Resume';
        }

        return 'New';
    }

    /** Not confirming that what was sent is missing leaves it unknown, so it fails. */
    private function declined(bool $checksNetwork): int
    {
        if ($checksNetwork) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function confirmation(Post $post, bool $checksNetwork): string
    {
        if ($checksNetwork && $post->platform === Platform::X) {
            return 'Did you check X and confirm the post is missing?';
        }

        if ($checksNetwork) {
            return 'Did you check Instagram and confirm the first comment is missing?';
        }

        return 'Queue a publish attempt for this post?';
    }
}
