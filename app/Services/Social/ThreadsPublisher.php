<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Dto\MediaItem;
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

    private const int MEDIA_PROCESSING_POLL_SECONDS = 3;

    private const int MEDIA_PROCESSING_POLLS = 30;

    private const int MEDIA_PROCESSING_WAIT_SECONDS = 90;

    private const int RESUMED_STATUS_POLLS = 1;

    private const int STATUS_RETRY_DELAY_SECONDS = 60;

    private const int STATUS_MAX_RETRIES = 120;

    private const string WORKFLOW_CAROUSEL_CHILDREN = 'carousel_children';

    private const string WORKFLOW_FINAL_CONTAINER = 'final_container';

    private const int MEDIA_READY_GRACE_SECONDS = 2;

    private string $baseUrl;

    private Post $post;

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

        $account = $post->socialAccount;

        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $rootHash = ThreadProgress::hash((string) $content, $post->mediaItems->map(fn (MediaItem $item): string => $item->id)->all());

        return $this->publishThread(
            $post,
            $rootHash,
            fn (): array => $this->publishSegment($account, $content, $post->mediaItems, $this->containerOptions($post, $content), $rootHash),
            fn (string $text, Collection $media, array $parent, array $root, ?array $poll, string $segmentHash): array => $this->publishReply($account, $text, $media, $parent, $poll, $segmentHash),
        );
    }

    /**
     * A reply of the thread, under the post before it, with its own poll.
     *
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $parent
     * @param  array<string, mixed>|null  $poll
     * @return array{id: string, url: ?string}
     */
    private function publishReply(SocialAccount $account, string $text, Collection $media, array $parent, ?array $poll, string $segmentHash): array
    {
        $options = ['reply_to_id' => (string) data_get($parent, 'id')];

        if (filled($poll)) {
            $options['poll_attachment'] = $this->pollAttachment($text, $media->isNotEmpty(), ['poll' => $poll]);
        }

        return $this->publishSegment($account, $text, $media, $options, $segmentHash);
    }

    /**
     * One post of the thread: text, a single image or video, or a carousel,
     * with the options of its own container.
     *
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishSegment(SocialAccount $account, ?string $content, Collection $media, array $options, string $segmentHash): array
    {
        $segmentKey = PublishCheckpoint::threadsSegment($segmentHash, $options);

        if ($media->isEmpty() && blank($content)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads text posts require content. Please add text to your post.',
                category: ErrorCategory::MediaFormat,
            );
        }

        return $this->publishMediaWithRetry(
            fn (): array => $this->publishOrResumeSegment($account, $content, $media, $options, $segmentKey),
        );
    }

    /**
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishOrResumeSegment(SocialAccount $account, ?string $content, Collection $media, array $options, string $segmentKey): array
    {
        $userId = $account->platform_user_id;
        $accessToken = $account->access_token;
        $workflow = $this->segmentWorkflow($segmentKey);

        if ($workflow !== null) {
            return $this->resumeWorkflow($userId, $accessToken, $content, $options, $workflow, $segmentKey);
        }

        if ($media->isEmpty()) {
            return $this->publishTextPost($userId, $accessToken, (string) $content, $options, $segmentKey);
        }

        if ($media->count() === 1) {
            return $this->publishSingleMedia($userId, $accessToken, $content, $media->first(), $options, $segmentKey);
        }

        return $this->publishCarousel($userId, $accessToken, $content, $media, $options, $segmentKey);
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $workflow
     * @return array{id: string, url: ?string}
     */
    private function resumeWorkflow(string $userId, string $accessToken, ?string $content, array $options, array $workflow, string $segmentKey): array
    {
        $mediaId = $this->workflowId($workflow, 'media_id');

        if ($mediaId !== null) {
            return $this->publishedMedia($mediaId, $accessToken);
        }

        $stage = data_get($workflow, 'stage');
        $containerId = $this->workflowId($workflow, 'container_id');

        if ($stage === self::WORKFLOW_FINAL_CONTAINER && $containerId !== null) {
            return $this->finishContainer($userId, $accessToken, $containerId, $segmentKey, self::RESUMED_STATUS_POLLS);
        }

        $children = $this->childContainerIds($workflow);

        if ($stage === self::WORKFLOW_CAROUSEL_CHILDREN && filled($children)) {
            return $this->finishCarousel($userId, $accessToken, $content, $children, $options, $segmentKey, self::RESUMED_STATUS_POLLS);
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
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishTextPost(string $userId, string $accessToken, string $content, array $options, string $segmentKey): array
    {
        $containerResponse = $this->socialHttp()->post("{$this->baseUrl}/{$userId}/threads", [
            'media_type' => 'TEXT',
            'text' => $content,
            ...$options,
            'access_token' => $accessToken,
        ]);

        if ($containerResponse->failed()) {
            Log::error('Threads container creation failed', [
                'status' => $containerResponse->status(),
                'body' => $this->redactResponseBody($containerResponse->body()),
            ]);
            $this->handleApiError($containerResponse);
        }

        $containerId = (string) $containerResponse->json('id');

        if (blank($containerId)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads did not accept the post. Please try again.',
                category: ErrorCategory::ServerError,
            );
        }

        return $this->finishContainer($userId, $accessToken, $containerId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishSingleMedia(string $userId, string $accessToken, ?string $content, MediaItem $media, array $options, string $segmentKey): array
    {
        $kind = $media->isVideo() ? 'video' : 'image';

        $containerResponse = $this->socialHttp()->post("{$this->baseUrl}/{$userId}/threads", [
            ...$this->mediaParams($media),
            'text' => $content,
            ...$options,
            'access_token' => $accessToken,
        ]);

        if ($containerResponse->failed()) {
            Log::error("Threads {$kind} container creation failed", [
                'status' => $containerResponse->status(),
                'body' => $this->redactResponseBody($containerResponse->body()),
            ]);
            $this->handleApiError($containerResponse);
        }

        $containerId = (string) $containerResponse->json('id');

        if (blank($containerId)) {
            throw new ThreadsPublishException(
                userMessage: "Threads did not accept the {$kind}. Please try again.",
                category: ErrorCategory::ServerError,
            );
        }

        return $this->finishContainer($userId, $accessToken, $containerId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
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
     * @param  Collection<int, MediaItem>  $mediaCollection
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function publishCarousel(string $userId, string $accessToken, ?string $content, Collection $mediaCollection, array $options, string $segmentKey): array
    {
        $childContainers = [];

        foreach ($mediaCollection as $media) {
            $containerResponse = $this->socialHttp()->post("{$this->baseUrl}/{$userId}/threads", [
                ...$this->mediaParams($media),
                'is_carousel_item' => 'true',
                'access_token' => $accessToken,
            ]);

            if ($containerResponse->failed()) {
                Log::error('Threads carousel item creation failed', [
                    'status' => $containerResponse->status(),
                    'body' => $this->redactResponseBody($containerResponse->body()),
                ]);

                $this->handleApiError($containerResponse);
            }

            $childId = (string) $containerResponse->json('id');

            if (blank($childId)) {
                Log::error('Threads carousel item creation returned no ID', ['body' => $this->redactResponseBody($containerResponse->body())]);

                throw new ThreadsPublishException(
                    userMessage: 'Threads did not accept a carousel item. Please try again.',
                    category: ErrorCategory::ServerError,
                );
            }

            $childContainers[] = $childId;
        }

        return $this->finishCarousel($userId, $accessToken, $content, $childContainers, $options, $segmentKey, self::MEDIA_PROCESSING_POLLS);
    }

    /**
     * @param  list<string>  $childContainers
     * @param  array<string, mixed>  $options
     * @return array{id: string, url: ?string}
     */
    private function finishCarousel(string $userId, string $accessToken, ?string $content, array $childContainers, array $options, string $segmentKey, int $statusPolls): array
    {
        $workflow = [
            'segment' => $segmentKey,
            'stage' => self::WORKFLOW_CAROUSEL_CHILDREN,
            'child_container_ids' => $childContainers,
        ];

        foreach ($childContainers as $childId) {
            $this->waitForMediaProcessing($childId, $accessToken, $workflow, $statusPolls);
        }

        $carouselResponse = $this->socialHttp()->post("{$this->baseUrl}/{$userId}/threads", [
            'media_type' => 'CAROUSEL',
            'text' => $content,
            'children' => implode(',', $childContainers),
            ...$options,
            'access_token' => $accessToken,
        ]);

        if ($carouselResponse->failed()) {
            Log::error('Threads carousel container creation failed', [
                'body' => $this->redactResponseBody($carouselResponse->body()),
            ]);
            $this->handleApiError($carouselResponse);
        }

        $carouselId = (string) $carouselResponse->json('id');

        if (blank($carouselId)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads did not accept the carousel. Please try again.',
                category: ErrorCategory::ServerError,
            );
        }

        return $this->finishContainer($userId, $accessToken, $carouselId, $segmentKey, self::MEDIA_PROCESSING_POLLS);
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
     * existing post instead of posting it twice.
     *
     * @return array{id: string, url: ?string}
     */
    private function finishContainer(string $userId, string $accessToken, string $containerId, string $segmentKey, int $statusPolls): array
    {
        $workflow = [
            'segment' => $segmentKey,
            'stage' => self::WORKFLOW_FINAL_CONTAINER,
            'container_id' => $containerId,
        ];

        $this->waitForMediaProcessing($containerId, $accessToken, $workflow, $statusPolls);

        return $this->publishContainer($userId, $accessToken, $containerId, $workflow);
    }

    /**
     * @param  array<string, mixed>  $workflow
     * @return array{id: string, url: ?string}
     */
    private function publishContainer(string $userId, string $accessToken, string $containerId, array $workflow): array
    {
        try {
            $publishResponse = $this->socialHttp()->post("{$this->baseUrl}/{$userId}/threads_publish", [
                'creation_id' => $containerId,
                'access_token' => $accessToken,
            ]);
        } catch (ConnectionException) {
            throw $this->pendingContainer($containerId, $workflow);
        }

        if ($publishResponse->failed()) {
            if (ThreadsMediaContainerNotFoundException::matches($publishResponse)) {
                throw ThreadsMediaContainerNotFoundException::fromApiResponse($publishResponse);
            }

            if ($publishResponse->serverError()) {
                throw $this->pendingContainer($containerId, $workflow);
            }

            Log::error('Threads publish failed', [
                'status' => $publishResponse->status(),
                'body' => $this->redactResponseBody($publishResponse->body()),
            ]);

            $this->handleApiError($publishResponse);
        }

        $mediaId = (string) $publishResponse->json('id');

        if (blank($mediaId)) {
            throw new ThreadsPublishException(
                userMessage: 'Threads did not accept the post. Please publish again.',
                category: ErrorCategory::ServerError,
            );
        }

        $this->rememberWorkflow([...$workflow, 'media_id' => $mediaId]);

        return $this->publishedMedia($mediaId, $accessToken);
    }

    /**
     * @return array{id: string, url: ?string}
     */
    private function publishedMedia(string $mediaId, string $accessToken): array
    {
        try {
            $permalinkResponse = $this->socialHttp()->get("{$this->baseUrl}/{$mediaId}", [
                'fields' => 'permalink',
                'access_token' => $accessToken,
            ]);
        } catch (ConnectionException) {
            return [
                'id' => $mediaId,
                'url' => null,
            ];
        }

        $permalink = $permalinkResponse->json('permalink');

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
    private function waitForMediaProcessing(string $containerId, string $accessToken, array $workflow, int $statusPolls): void
    {
        $deadline = now()->addSeconds(self::MEDIA_PROCESSING_WAIT_SECONDS);

        for ($poll = 0; $poll < $statusPolls; $poll++) {
            if ($poll > 0) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    break;
                }

                Sleep::for(self::MEDIA_PROCESSING_POLL_SECONDS)->seconds();
            }

            $status = $this->containerStatus($containerId, $accessToken);

            if ($status === ContainerStatus::Finished) {
                Sleep::for(self::MEDIA_READY_GRACE_SECONDS)->seconds();

                return;
            }

            if ($status === ContainerStatus::Published) {
                return;
            }

            if ($status === ContainerStatus::Error) {
                throw new ThreadsPublishException(
                    userMessage: 'Threads media processing failed. Please try a different file.',
                    category: ErrorCategory::ServerError,
                );
            }

            if ($status === ContainerStatus::Expired) {
                throw ThreadsMediaContainerNotFoundException::expired();
            }
        }

        throw $this->pendingContainer($containerId, $workflow);
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function pendingContainer(string $containerId, array $workflow): PlatformUnavailableException
    {
        return new PlatformUnavailableException(
            message: "Threads is still processing container {$containerId}",
            context: [PublishCheckpoint::THREADS_WORKFLOW => $workflow],
            retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
            maxRetries: self::STATUS_MAX_RETRIES,
            failure: new ThreadsPublishException(
                userMessage: 'Threads took too long to process the media. Please try again.',
                category: ErrorCategory::ServerError,
            ),
        );
    }

    /**
     * A lost connection or a transient Graph error reads as still processing,
     * so the wait goes on; a container Threads no longer has starts over.
     */
    private function containerStatus(string $containerId, string $accessToken): ?ContainerStatus
    {
        try {
            $statusResponse = $this->socialHttp()->get("{$this->baseUrl}/{$containerId}", [
                'fields' => 'status',
                'access_token' => $accessToken,
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($statusResponse->successful()) {
            return ContainerStatus::tryFrom((string) $statusResponse->json('status'));
        }

        if (ThreadsMediaContainerNotFoundException::matches($statusResponse)) {
            throw ThreadsMediaContainerNotFoundException::fromApiResponse($statusResponse);
        }

        if (GraphError::isTransientFailure($statusResponse)) {
            return null;
        }

        $this->handleApiError($statusResponse);
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function rememberWorkflow(array $workflow): void
    {
        $this->post->writePublication([
            'error_context' => [...($this->post->error_context ?? []), PublishCheckpoint::THREADS_WORKFLOW => $workflow],
        ]);
    }

    private function forgetWorkflow(): void
    {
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

        return $topicTag === '' ? [] : ['topic_tag' => $topicTag];
    }

    private function handleApiError(Response $response): never
    {
        throw ThreadsPublishException::fromApiResponse($response);
    }
}
