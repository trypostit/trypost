<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Dto\MediaItem;
use App\Dto\Post\ThreadSegmentToPublish;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\Threads\ContainerStatus;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\ThreadsMediaContainerNotFoundException;
use App\Exceptions\Social\ThreadsPublishException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\Concerns\HasSocialHttpClient;
use App\Services\Social\Concerns\PublishesThreads;
use App\Services\Social\Meta\GraphError;
use App\Support\PostPlatformMetaRules;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\PublishContentValidator;
use App\Support\Social\ThreadProgress;
use App\Support\Social\ThreadsPoll;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class ThreadsPublisher
{
    use HasSocialHttpClient, PublishesThreads;

    private const int MEDIA_PUBLICATION_MAX_ATTEMPTS = 3;

    private const int MEDIA_PROCESSING_POLLS = 30;

    private const int MEDIA_PROCESSING_POLL_SECONDS = 3;

    private const int MEDIA_PROCESSING_WAIT_SECONDS = 90;

    private const int MEDIA_READY_GRACE_SECONDS = 2;

    private const int RESUMED_STATUS_POLLS = 1;

    private const int STATUS_RETRY_DELAY_SECONDS = 60;

    private const int STATUS_MAX_RETRIES = 120;

    private const string WORKFLOW_CAROUSEL_CHILDREN = 'carousel_children';

    private string $baseUrl;

    /** Null for an inbox reply, which has no post to keep a checkpoint on. */
    private ?Post $post = null;

    private SocialAccount $account;

    public function __construct()
    {
        $this->baseUrl = config('trypost.platforms.threads.graph_api');
    }

    public function publish(Post $post): array
    {
        $this->post = $post;
        PublishContentValidator::validate($post);

        if ($post->content_type === ContentType::ThreadsGhostPost && $post->mediaItems->isNotEmpty()) {
            throw new ThreadsPublishException(
                userMessage: __('posts.form.warnings.text_only'),
                category: ErrorCategory::MediaFormat,
            );
        }

        $content = app(ContentSanitizer::class)->forPost($post);

        $this->account = $post->socialAccount;

        if ($this->account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($this->account);
        }

        $rootHash = ThreadProgress::hash((string) $content, $post->mediaItems);

        return $this->publishThread(
            $post,
            $rootHash,
            fn (): array => $this->publishSegment($content, $post->mediaItems, $this->containerOptions($post, $content), $rootHash),
            $this->publishReply(...),
        );
    }

    /**
     * Publishes a text reply to a post or to a reply.
     *
     * @see https://developers.facebook.com/documentation/threads/retrieve-and-manage-replies/create-replies.md
     *
     * @return array{id: string, url: ?string}
     */
    public function replyTo(SocialAccount $account, string $replyToId, string $text): array
    {
        $this->account = $account;

        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $options = ['reply_to_id' => $replyToId];
        $segmentKey = PublishCheckpoint::threadsSegment(ThreadProgress::hash($text, collect()), $options);

        return $this->publishMediaWithRetry(function () use ($text, $options, $segmentKey): array {
            $containerId = $this->createContainer([...$this->segmentSource(collect()), 'text' => $text, ...$options]);

            return $this->finishContainer($containerId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
        });
    }

    /**
     * A reply of the thread, under the post before it, with its own poll.
     *
     * @param  array<string, mixed>  $parent
     * @return array{id: string, url: ?string}
     */
    private function publishReply(ThreadSegmentToPublish $reply, array $parent): array
    {
        $options = ['reply_to_id' => (string) data_get($parent, 'id')];

        if (filled($reply->poll)) {
            $options['poll_attachment'] = $this->pollAttachment($reply->text, $reply->media->isNotEmpty(), ['poll' => $reply->poll]);
        }

        return $this->publishSegment($reply->text, $reply->media, $options, $reply->hash);
    }

    /**
     * One post of the thread: text, a single image or video, or a carousel,
     * with the options of its own container.
     *
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishSegment(?string $content, Collection $media, array $options, string $segmentHash): array
    {
        if ($media->isEmpty() && blank($content)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads text posts require content. Please add text to your post.',
                category: ErrorCategory::MediaFormat,
            );
        }

        $segmentKey = PublishCheckpoint::threadsSegment($segmentHash, $options);

        return $this->publishMediaWithRetry(fn (): array => $this->publishOrResumeSegment($content, $media, $options, $segmentKey));
    }

    /**
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishOrResumeSegment(?string $content, Collection $media, array $options, string $segmentKey): array
    {
        $workflow = $this->segmentWorkflow($segmentKey);

        if (filled($workflow)) {
            return $this->resumeWorkflow($content, $options, $workflow, $segmentKey);
        }

        if ($media->count() > 1) {
            return $this->publishCarousel($content, $media, $options, $segmentKey);
        }

        $containerId = $this->createContainer([...$this->segmentSource($media), 'text' => $content, ...$options]);

        return $this->finishContainer($containerId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
    }

    /**
     * @param  Collection<int, MediaItem>  $media
     * @return array<string, string>
     */
    private function segmentSource(Collection $media): array
    {
        if ($media->isEmpty()) {
            return ['media_type' => 'TEXT'];
        }

        return $this->mediaParams($media->first());
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $workflow
     * @return array{id: string, url: ?string}
     */
    private function resumeWorkflow(?string $content, array $options, array $workflow, string $segmentKey): array
    {
        $mediaId = $this->workflowId($workflow, 'media_id');

        if (filled($mediaId)) {
            return $this->publishedMedia($mediaId);
        }

        $stage = data_get($workflow, 'stage');
        $containerId = $this->workflowId($workflow, 'container_id');

        if ($stage === PublishCheckpoint::WORKFLOW_FINAL_CONTAINER && filled($containerId)) {
            return $this->finishContainer($containerId, $segmentKey, self::RESUMED_STATUS_POLLS, PublishCheckpoint::containerPublishMayBeSent($workflow));
        }

        $children = $this->childContainerIds($workflow);

        if ($stage === self::WORKFLOW_CAROUSEL_CHILDREN && filled($children)) {
            return $this->finishCarousel($content, $children, $options, $segmentKey, self::RESUMED_STATUS_POLLS);
        }

        throw new ThreadsPublishException(
            userMessage: 'Threads publish state is invalid and cannot be resumed.',
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * The container of this segment, unless the checkpoint was left by another
     * segment of the thread or by content edited since, which start over. A
     * reply's key holds the post it replies to, so a reply with the same text
     * as the post before it never resumes that post's container.
     *
     * @return array<string, mixed>|null
     */
    private function segmentWorkflow(string $segmentKey): ?array
    {
        $workflow = PublishCheckpoint::threadsWorkflow($this->post->error_context);

        if (data_get($workflow, 'segment') !== $segmentKey) {
            return null;
        }

        return $workflow;
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function workflowId(array $workflow, string $key): ?string
    {
        $id = data_get($workflow, $key);

        if (! is_string($id)) {
            return null;
        }

        return filled($id) ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    private function childContainerIds(array $workflow): array
    {
        return collect(Arr::wrap(data_get($workflow, 'child_container_ids')))
            ->filter(fn (mixed $id): bool => is_string($id) && filled($id))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function createContainer(array $params): string
    {
        $response = $this->socialHttp()->post("{$this->baseUrl}/{$this->account->platform_user_id}/threads", [
            ...$params,
            'access_token' => $this->account->access_token,
        ]);

        if ($response->failed()) {
            Log::error('Threads container creation failed', [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            $this->handleApiError($response);
        }

        $containerId = (string) $response->json('id');

        if (blank($containerId)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads did not accept the post. Please try again.',
                category: ErrorCategory::ServerError,
            );
        }

        return $containerId;
    }

    /**
     * The container fields of one image or video: its type, its URL and its
     * alt text, which Threads takes on both.
     *
     * @return array<string, string>
     */
    private function mediaParams(MediaItem $media): array
    {
        $params = $this->mediaSource($media);
        $alt = $media->altTextFor(Platform::Threads);

        if (blank($alt)) {
            return $params;
        }

        return [...$params, 'alt_text' => $alt];
    }

    /**
     * @return array{media_type: string, video_url?: string, image_url?: string}
     */
    private function mediaSource(MediaItem $media): array
    {
        if ($media->isVideo()) {
            return ['media_type' => 'VIDEO', 'video_url' => $media->url];
        }

        return ['media_type' => 'IMAGE', 'image_url' => $media->url];
    }

    /**
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishCarousel(?string $content, Collection $media, array $options, string $segmentKey): array
    {
        $children = $media
            ->map(fn (MediaItem $item): string => $this->createContainer([...$this->mediaParams($item), 'is_carousel_item' => 'true']))
            ->values()
            ->all();

        return $this->finishCarousel($content, $children, $options, $segmentKey, self::MEDIA_PROCESSING_POLLS);
    }

    /**
     * @param  list<string>  $children
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function finishCarousel(?string $content, array $children, array $options, string $segmentKey, int $statusPolls): array
    {
        $workflow = [
            'segment' => $segmentKey,
            'stage' => self::WORKFLOW_CAROUSEL_CHILDREN,
            'child_container_ids' => $children,
        ];

        foreach ($children as $childId) {
            $this->waitForMediaProcessing($childId, $workflow, $statusPolls);
        }

        $carouselId = $this->createContainer([
            'media_type' => 'CAROUSEL',
            'text' => $content,
            'children' => implode(',', $children),
            ...$options,
        ]);

        return $this->finishContainer($carouselId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
    }

    /**
     * @param  callable(): array{id: string, url: ?string}  $publish
     * @return array{id: string, url: ?string}
     */
    private function publishMediaWithRetry(callable $publish): array
    {
        for ($attempt = 1; $attempt <= self::MEDIA_PUBLICATION_MAX_ATTEMPTS; $attempt++) {
            try {
                return $publish();
            } catch (ThreadsMediaContainerNotFoundException $exception) {
                if ($attempt === self::MEDIA_PUBLICATION_MAX_ATTEMPTS) {
                    throw $exception;
                }

                $this->forgetWorkflow();
            }
        }

        throw new ThreadsPublishException(
            userMessage: 'Threads did not accept the post. Please publish again.',
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * A container already published (the job stopped before it saved the
     * post's id) is published again: Threads then answers with the id of the
     * existing post instead of posting it twice. A container is marked not sent
     * while it processes; a resumed one whose publish may have gone out (marked
     * sent, or checkpointed before the mark) is marked sent while its status is read.
     *
     * @return array{id: string, url: ?string}
     */
    private function finishContainer(string $containerId, string $segmentKey, int $statusPolls, bool $publishMayBeSent = false): array
    {
        $workflow = [
            'segment' => $segmentKey,
            'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER,
            'container_id' => $containerId,
            PublishCheckpoint::PUBLISH_SENT => false,
        ];

        $this->waitForMediaProcessing($containerId, PublishCheckpoint::markedSent($workflow, $publishMayBeSent), $statusPolls);

        return $this->publishContainer($containerId, $workflow);
    }

    /**
     * The workflow is marked sent before threads_publish goes out and keeps the
     * mark until Threads answers: a timeout, a transient Graph error or a success
     * without an id keeps it, and only a refusal, a rate limit included, drops it.
     *
     * @param  array<string, mixed>  $workflow
     * @return array{id: string, url: ?string}
     */
    private function publishContainer(string $containerId, array $workflow): array
    {
        $sentWorkflow = PublishCheckpoint::markedSent($workflow);
        $this->rememberWorkflow($sentWorkflow);

        try {
            $response = $this->socialHttp()->post("{$this->baseUrl}/{$this->account->platform_user_id}/threads_publish", [
                'creation_id' => $containerId,
                'access_token' => $this->account->access_token,
            ]);
        } catch (ConnectionException) {
            throw $this->pendingContainer($containerId, $sentWorkflow);
        }

        if (ThreadsMediaContainerNotFoundException::matches($response)) {
            $this->rememberWorkflow($workflow);

            throw ThreadsMediaContainerNotFoundException::fromApiResponse($response);
        }

        if ($this->publishMayHaveGoneOut($response)) {
            throw $this->pendingContainer($containerId, $sentWorkflow);
        }

        if ($response->failed()) {
            Log::error('Threads publish failed', [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            $this->rememberWorkflow($workflow);
            $this->handleApiError($response);
        }

        $mediaId = (string) $response->json('id');

        if (blank($mediaId)) {
            throw $this->pendingContainer($containerId, $sentWorkflow);
        }

        $this->rememberWorkflow([...$sentWorkflow, 'media_id' => $mediaId]);

        return $this->publishedMedia($mediaId);
    }

    /**
     * A rate limit is Threads refusing the request, not an unanswered send, so
     * it waits for a limit retry instead of being kept as maybe sent.
     */
    private function publishMayHaveGoneOut(Response $response): bool
    {
        if ($response->serverError()) {
            return true;
        }

        if (GraphError::isRateLimit($response)) {
            return false;
        }

        return GraphError::isTransientFailure($response);
    }

    /**
     * @return array{id: string, url: ?string}
     */
    private function publishedMedia(string $mediaId): array
    {
        $permalink = rescue(fn (): mixed => $this->socialHttp()->get("{$this->baseUrl}/{$mediaId}", [
            'fields' => 'permalink',
            'access_token' => $this->account->access_token,
        ])->json('permalink'), report: false);

        return [
            'id' => $mediaId,
            'url' => is_string($permalink) ? $permalink : null,
        ];
    }

    /**
     * Threads fetches and transcodes a video after the container is created,
     * which takes minutes for a large one. Past a short wait in this job, the
     * job is released and resumes on the same container, never a new one,
     * reading its status once a minute as Meta recommends. The wait in the job
     * is bounded in time too, since a hanging read can take two minutes.
     *
     * @param  array<string, mixed>  $workflow
     */
    private function waitForMediaProcessing(string $containerId, array $workflow, int $statusPolls): void
    {
        $deadline = now()->addSeconds(self::MEDIA_PROCESSING_WAIT_SECONDS);

        for ($poll = 0; $poll < $statusPolls; $poll++) {
            if ($poll > 0) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    break;
                }

                Sleep::for(self::MEDIA_PROCESSING_POLL_SECONDS)->seconds();
            }

            $status = $this->containerStatus($containerId);

            if ($status === ContainerStatus::Finished) {
                Sleep::for(self::MEDIA_READY_GRACE_SECONDS)->seconds();

                return;
            }

            if ($status === ContainerStatus::Published) {
                return;
            }

            if ($status === ContainerStatus::Error) {
                $this->rememberNotPublished($workflow);

                throw (new ThreadsPublishException(
                    userMessage: 'Threads media processing failed. Please try a different file.',
                    category: ErrorCategory::ServerError,
                ))->asPublishedNothing();
            }

            if ($status === ContainerStatus::Expired) {
                throw ThreadsMediaContainerNotFoundException::expired();
            }
        }

        throw $this->pendingContainer($containerId, $workflow);
    }

    /**
     * A container whose publish may have gone out fails, once the retries are
     * spent, as unavailable, which a retry resumes; one never sent starts over.
     *
     * @param  array<string, mixed>  $workflow
     */
    private function pendingContainer(string $containerId, array $workflow): PlatformUnavailableException
    {
        return new PlatformUnavailableException(
            message: "Threads is still processing container {$containerId}",
            context: [PublishCheckpoint::THREADS_WORKFLOW => $workflow],
            retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
            maxRetries: self::STATUS_MAX_RETRIES,
            failure: $this->processingTimeout($workflow),
        );
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function processingTimeout(array $workflow): ?ThreadsPublishException
    {
        if (PublishCheckpoint::containerPublishMayBeSent($workflow)) {
            return null;
        }

        return new ThreadsPublishException(
            userMessage: 'Threads took too long to process the media. Please try again.',
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * A lost connection or a transient Graph error reads as still processing,
     * so the wait goes on; a container Threads no longer has starts over.
     */
    private function containerStatus(string $containerId): ?ContainerStatus
    {
        try {
            $response = $this->socialHttp()->get("{$this->baseUrl}/{$containerId}", [
                'fields' => 'status',
                'access_token' => $this->account->access_token,
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->successful()) {
            return ContainerStatus::tryFrom((string) $response->json('status'));
        }

        if (ThreadsMediaContainerNotFoundException::matches($response)) {
            throw ThreadsMediaContainerNotFoundException::fromApiResponse($response);
        }

        if (GraphError::isTransientFailure($response)) {
            return null;
        }

        $this->handleApiError($response);
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function rememberWorkflow(array $workflow): void
    {
        if (blank($this->post)) {
            return;
        }

        $this->post->writePublication([
            'error_context' => [...($this->post->error_context ?? []), PublishCheckpoint::THREADS_WORKFLOW => $workflow],
        ]);
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function rememberNotPublished(array $workflow): void
    {
        transform(PublishCheckpoint::notPublishedFinalContainer($workflow), $this->rememberWorkflow(...));
    }

    private function forgetWorkflow(): void
    {
        if (blank($this->post)) {
            return;
        }

        $context = $this->post->error_context ?? [];

        if (! Arr::has($context, PublishCheckpoint::THREADS_WORKFLOW)) {
            return;
        }

        $this->post->writePublication(['error_context' => Arr::except($context, PublishCheckpoint::THREADS_WORKFLOW)]);
    }

    /**
     * What the container takes besides the text and media: a ghost post is
     * marked as one, a poll carries its choices, and a post its topic.
     *
     * @return array<string, mixed>
     */
    private function containerOptions(Post $post, ?string $content): array
    {
        if ($post->content_type === ContentType::ThreadsGhostPost) {
            return ['is_ghost_post' => 'true'];
        }

        if ($post->content_type === ContentType::ThreadsPoll) {
            return [...$this->postOptions($post), 'poll_attachment' => $this->pollAttachment($content, $post->mediaItems->isNotEmpty(), $post->meta)];
        }

        return $this->postOptions($post);
    }

    /**
     * A poll goes on a text post or reply only, with its question and choices,
     * sent as a JSON string as the Threads docs show it (like Instagram's
     * nested parameters).
     */
    private function pollAttachment(?string $content, bool $hasMedia, ?array $meta): string
    {
        $violation = ThreadsPoll::publishViolation($content, $hasMedia, $meta);

        if (filled($violation)) {
            throw new ThreadsPublishException(userMessage: $violation, category: ErrorCategory::ContentPolicy);
        }

        return (string) json_encode(ThreadsPoll::payload($meta));
    }

    /**
     * @return array<string, string>
     */
    private function postOptions(Post $post): array
    {
        $topicTag = PostPlatformMetaRules::threadsTopicTag((string) data_get($post->meta, 'topic_tag'));

        return filled($topicTag) ? ['topic_tag' => $topicTag] : [];
    }

    private function handleApiError(Response $response): never
    {
        throw ThreadsPublishException::fromApiResponse($response);
    }
}
