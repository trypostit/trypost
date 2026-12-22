<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Facebook\AiLabelFailure;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\FacebookPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\Post;
use App\Services\Social\FacebookPublisher;
use App\Support\Social\CoverRetry;
use App\Support\Social\FacebookAiLabel;
use App\Support\Social\FacebookCover;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Adds the AI label to a Facebook post that is already live. Facebook refuses
 * it on a video it is still processing, with the same error as a missing
 * permission, so a video is labeled only once it is ready. Whatever happens
 * here leaves the post published, with a warning at most.
 */
class LabelFacebookPost implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int CHECK_EVERY_SECONDS = 60;

    public int $tries = 30;

    public int $backoff = self::CHECK_EVERY_SECONDS;

    public bool $deleteWhenMissingModels = true;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public Post $post)
    {
        $this->onQueue($post->platform->queue());
    }

    public function uniqueId(): string
    {
        return $this->post->id;
    }

    public function handle(FacebookPublisher $publisher): void
    {
        $this->post->refresh();

        if (! FacebookAiLabel::isAwaitedBy($this->post)) {
            return;
        }

        if ($this->post->socialAccount()->connected()->doesntExist()) {
            FacebookAiLabel::recordWarning($this->post, AiLabelFailure::NotConnected);

            return;
        }

        try {
            $pagePostId = $publisher->labelablePostId($this->post);

            if (blank($pagePostId)) {
                $this->tryAgain(self::CHECK_EVERY_SECONDS);

                return;
            }

            $publisher->labelAsAiGenerated($this->post, $pagePostId);
        } catch (PlatformUnavailableException $exception) {
            $this->tryAgain(CoverRetry::delayAfter($this->attempts(), $exception->retryDelaySeconds), FacebookCover::unavailable($exception));
        } catch (TokenExpiredException) {
            FacebookAiLabel::recordWarning($this->post, AiLabelFailure::TokenExpired);
        } catch (FacebookPublishException $exception) {
            $this->settle($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $post = Post::find($this->post->id);

        if (filled($post) && FacebookAiLabel::isAwaitedBy($post)) {
            FacebookAiLabel::recordWarning($post, AiLabelFailure::GaveUp);
        }
    }

    private function settle(FacebookPublishException $exception): void
    {
        $detail = FacebookCover::retried($exception);

        if ($exception->isLimit() || $exception->category === ErrorCategory::ServerError) {
            $this->tryAgain(CoverRetry::delayAfter($this->attempts(), CoverRetry::delayUntil($exception->retryAt)), $detail);

            return;
        }

        if ($exception->category === ErrorCategory::MediaFormat) {
            FacebookAiLabel::recordWarning($this->post, AiLabelFailure::ProcessingFailed, $detail);

            return;
        }

        FacebookAiLabel::recordWarning($this->post, AiLabelFailure::Refused, $detail);
    }

    /**
     * @param  array<string, int|string>  $detail
     */
    private function tryAgain(int $delaySeconds, array $detail = []): void
    {
        if ($this->attempts() >= $this->tries) {
            FacebookAiLabel::recordWarning($this->post, AiLabelFailure::GaveUp, $detail);

            return;
        }

        $this->release($delaySeconds);
    }
}
