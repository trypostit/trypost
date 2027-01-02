<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Dto\MediaItem;
use App\Dto\Post\ThreadSegmentToPublish;
use App\Enums\Instagram\ContainerStatus;
use App\Enums\Instagram\TrialGraduation;
use App\Enums\Media\CoverSource;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\InstagramCommentSkippedException;
use App\Exceptions\Social\InstagramPublishException;
use App\Exceptions\Social\SocialPublishException;
use App\Models\Post;
use App\Services\Social\Concerns\HasSocialHttpClient;
use App\Services\Social\Concerns\HostsProcessedImages;
use App\Services\Social\Concerns\PublishesThreads;
use App\Services\Social\Meta\GraphError;
use App\Support\PostPlatformMetaRules;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\PublishContentValidator;
use App\Support\Social\ThreadProgress;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class InstagramPublisher
{
    use HasSocialHttpClient;
    use HostsProcessedImages;
    use PublishesThreads;

    private string $baseUrl;

    private Post $post;

    private const int STATUS_RETRY_DELAY_SECONDS = 60;

    /** Two hours of delayed retries for processing and transient Graph failures. */
    private const int STATUS_MAX_RETRIES = 120;

    private const string COVER_MIME_TYPE = 'image/jpeg';

    private const int COVER_MAX_BYTES = 8 * 1024 * 1024;

    private const string WORKFLOW_CAROUSEL_CHILDREN = 'carousel_children';

    /** The result key of a post published without its first comment (`InstagramCommentSkippedException`). */
    public const string COMMENT_SKIPPED = 'instagram_comment_skipped';

    /**
     * @return array{id: string, url: ?string, thread_reply_ids?: list<string>, instagram_comment_skipped?: true}
     */
    public function publish(Post $post): array
    {
        $this->post = $post;
        PublishContentValidator::validate($post);

        $account = $post->socialAccount;
        $this->baseUrl = $account->platform->graphApiUrl();

        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $instagramId = $account->platform_user_id;
        $accessToken = $account->access_token;
        $content = app(ContentSanitizer::class)->forPost($post);
        $rootHash = ThreadProgress::hash($content ?? '', $post->mediaItems);

        try {
            return $this->publishThread(
                $post,
                $rootHash,
                fn (): array => $this->publishMedia($instagramId, $accessToken, $content),
                fn (ThreadSegmentToPublish $reply, array $parent, array $root): array => $this->publishFirstComment($root, $reply->text, $accessToken),
            );
        } catch (InstagramCommentSkippedException $skipped) {
            return [
                'id' => $skipped->root['id'],
                'url' => data_get($skipped->root, 'url'),
                self::COMMENT_SKIPPED => true,
            ];
        }
    }

    /**
     * @return array{id: string, url: ?string, container_id_only?: true}
     */
    private function publishMedia(string $instagramId, string $accessToken, ?string $content): array
    {
        $pendingWorkflow = PublishCheckpoint::instagramWorkflow($this->post->error_context);

        if ($pendingWorkflow !== null) {
            return $this->resumeWorkflow($instagramId, $accessToken, $content, $pendingWorkflow);
        }

        $media = $this->post->mediaItems;

        throw_if(
            $media->isEmpty(),
            InstagramPublishException::class,
            userMessage: 'Instagram requires at least one image or video.',
            category: ErrorCategory::MediaFormat,
        );

        $firstMedia = $media->first();
        $contentType = $this->post->content_type;

        return match ($contentType) {
            ContentType::InstagramReel => $this->publishReel($instagramId, $accessToken, $content, $firstMedia),
            ContentType::InstagramStory => $this->publishStory($instagramId, $accessToken, $firstMedia),
            ContentType::InstagramFeed => $this->publishFeed($instagramId, $accessToken, $content, $media),
            default => throw new InstagramPublishException(
                userMessage: "Unsupported Instagram content type: {$contentType?->value}",
                category: ErrorCategory::ContentPolicy,
            ),
        };
    }

    /**
     * @param  array{id: string, container_id_only?: true}  $root
     * @return array{id: string}
     */
    private function publishFirstComment(array $root, string $text, string $accessToken): array
    {
        throw_if(data_get($root, 'container_id_only') === true, InstagramCommentSkippedException::class, $root);

        $context = $this->post->error_context ?? [];
        if (PublishCheckpoint::instagramCommentIsUnconfirmed($context)) {
            throw $this->unconfirmedComment();
        }

        // A redelivered job must treat a comment in flight as unconfirmed.
        $this->post->writePublication([
            'error_context' => [...$context, PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true],
        ]);

        $mediaId = $root['id'];
        try {
            $response = $this->socialHttp()
                ->retry(1, throw: false)
                ->asForm()
                ->post("{$this->baseUrl}/{$mediaId}/comments", [
                    'message' => $text,
                    'access_token' => $accessToken,
                ]);
        } catch (ConnectionException) {
            throw $this->unconfirmedComment();
        }

        if ($this->commentResponseIsUnconfirmed($response)) {
            throw $this->unconfirmedComment($response);
        }

        if ($response->failed()) {
            $this->post->writePublication(['error_context' => $context]);
            $this->handleApiError($response);
        }

        $commentId = $this->stringId($response->json('id'));

        throw_if(blank($commentId), fn (): InstagramPublishException => $this->unconfirmedComment($response));

        return ['id' => $commentId];
    }

    private function commentResponseIsUnconfirmed(Response $response): bool
    {
        if ($response->serverError() || $response->requestTimeout()) {
            return true;
        }

        if (! $response->failed()) {
            return false;
        }

        return $this->publishMayHaveGoneOut($response);
    }

    private function unconfirmedComment(?Response $response = null): InstagramPublishException
    {
        return new InstagramPublishException(
            userMessage: __('posts.errors.instagram.comment_unconfirmed'),
            category: ErrorCategory::ServerError,
            rawResponse: $response?->body(),
        );
    }

    /** @param  Collection<int, MediaItem>  $media */
    private function publishFeed(string $instagramId, string $accessToken, ?string $content, Collection $media): array
    {
        if ($media->count() > 1) {
            return $this->publishCarousel($instagramId, $accessToken, $content, $media);
        }

        $firstMedia = $media->first();

        if ($firstMedia->isVideo()) {
            return $this->publishReel($instagramId, $accessToken, $content, $firstMedia);
        }

        return $this->publishSingleImage($instagramId, $accessToken, $content, $firstMedia);
    }

    private function publishSingleImage(string $instagramId, string $accessToken, ?string $content, MediaItem $media): array
    {
        $params = [
            'image_url' => $media->url,
            'caption' => $content,
            'access_token' => $accessToken,
        ];

        $alt = $media->altTextFor(Platform::Instagram);

        if ($alt !== null) {
            $params['alt_text'] = $alt;
        }

        $params = [...$params, ...$this->jsonListParam('user_tags', $media->userTags()), ...$this->sharedOptions(), ...$this->collaboratorsParam()];

        $containerId = $this->createContainer($instagramId, $params, 'container');

        return $this->finishContainer($instagramId, $accessToken, $containerId);
    }

    private function publishReel(string $instagramId, string $accessToken, ?string $content, MediaItem $media): array
    {
        $containerId = $this->createContainer($instagramId, [
            'video_url' => $media->url,
            'caption' => $content,
            'media_type' => 'REELS',
            'access_token' => $accessToken,
            ...$this->reelCoverParam($media),
            ...$this->sharedOptions(),
            ...$this->collaboratorsParam(),
            ...$this->reelOptions(),
        ], 'reel container');

        return $this->finishContainer($instagramId, $accessToken, $containerId);
    }

    private function publishStory(string $instagramId, string $accessToken, MediaItem $media): array
    {
        $isVideo = $media->isVideo();

        $params = [
            'media_type' => 'STORIES',
            'access_token' => $accessToken,
            ...$this->sharedOptions(),
        ];

        if ($isVideo) {
            $params['video_url'] = $media->url;
        } else {
            $dimensions = ContentType::InstagramStory->preferredImageDimensions();
            $params['image_url'] = $this->fitImageToCanvas($media->url, data_get($dimensions, 'width'), data_get($dimensions, 'height'));
            $params = [...$params, ...$this->jsonListParam('user_tags', array_map(
                fn (array $tag): array => ['username' => $tag['username']],
                $media->userTags(),
            ))];
        }

        $containerId = $this->createContainer($instagramId, $params, 'story container');

        return $this->finishContainer($instagramId, $accessToken, $containerId);
    }

    /** @param  Collection<int, MediaItem>  $mediaCollection */
    private function publishCarousel(string $instagramId, string $accessToken, ?string $content, Collection $mediaCollection): array
    {
        // Step 1: Create containers for each media item
        $childContainers = [];
        $processingChildContainers = [];
        $failedResponse = null;

        foreach ($mediaCollection as $media) {
            $isVideo = $media->isVideo();

            $params = [
                'is_carousel_item' => 'true',
                'access_token' => $accessToken,
            ];

            if ($isVideo) {
                $params['video_url'] = $media->url;
                $params['media_type'] = 'VIDEO';
                $params = [...$params, ...$this->thumbOffsetParam($media)];
            } else {
                $params['image_url'] = $media->url;

                $alt = $media->altTextFor(Platform::Instagram);

                if ($alt !== null) {
                    $params['alt_text'] = $alt;
                }

                $params = [...$params, ...$this->jsonListParam('user_tags', $media->userTags())];
            }

            $containerResponse = $this->socialHttp()->post("{$this->baseUrl}/{$instagramId}/media", $params);

            if ($containerResponse->failed()) {
                Log::error('Instagram carousel item creation failed', [
                    'body' => $this->redactResponseBody($containerResponse->body()),
                ]);

                $failedResponse = $containerResponse;

                continue;
            }

            $childId = $this->stringId(data_get($containerResponse->json(), 'id'));

            if ($childId === null) {
                Log::error('Instagram carousel item creation returned no ID', ['body' => $this->redactResponseBody($containerResponse->body())]);

                continue;
            }

            $childContainers[] = $childId;

            if ($isVideo) {
                $processingChildContainers[] = $childId;
            }
        }

        if (blank($childContainers) && $failedResponse instanceof Response) {
            $this->failContainerCreation($failedResponse, 'carousel item');
        }

        if (blank($childContainers)) {
            throw new InstagramPublishException(
                userMessage: 'Failed to create any carousel items',
                category: ErrorCategory::ServerError,
            );
        }

        return $this->finishCarousel($instagramId, $accessToken, $content, $childContainers, $processingChildContainers);
    }

    /**
     * Instagram reads list parameters (`user_tags`, `collaborators`) as JSON
     * arrays, and an empty one is left out.
     *
     * @param  list<mixed>  $values
     * @return array<string, string>
     */
    private function jsonListParam(string $name, array $values): array
    {
        return $values === [] ? [] : [$name => (string) json_encode($values)];
    }

    /**
     * Options Instagram accepts on every container except carousel children,
     * which never get the AI label.
     *
     * @return array<string, string>
     */
    private function sharedOptions(): array
    {
        return array_filter([
            'is_ai_generated' => data_get($this->post->meta, 'is_ai_generated') === true ? 'true' : null,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * Reel-only options. A feed video is also sent as REELS, so these apply only
     * when the user picked the Reel content type.
     *
     * @return array<string, string>
     */
    private function reelOptions(): array
    {
        if ($this->post->content_type !== ContentType::InstagramReel) {
            return [];
        }

        return array_filter([
            'share_to_feed' => data_get($this->post->meta, 'share_to_feed', true) ? 'true' : 'false',
            'trial_params' => $this->trialParams(),
            'audio_configuration' => $this->audioConfiguration(),
        ]);
    }

    /**
     * A trial reel is shown to non-followers first, then graduated by hand
     * or by Instagram when it performs well.
     */
    private function trialParams(): ?string
    {
        return transform(
            TrialGraduation::tryFrom((string) data_get($this->post->meta, 'trial_graduation')),
            fn (TrialGraduation $graduation): string => (string) json_encode(['graduation_strategy' => $graduation->value]),
        );
    }

    /**
     * The picked music, which the Audio API only takes from an account
     * connected through Facebook. A volume left out is Instagram's default.
     */
    private function audioConfiguration(): ?string
    {
        $audioId = data_get($this->post->meta, 'audio.id');

        if (blank($audioId)) {
            return null;
        }

        if ($this->post->socialAccount?->platform !== Platform::InstagramFacebook) {
            throw new InstagramPublishException(
                userMessage: __('posts.form.instagram.music.requires_facebook'),
                category: ErrorCategory::ContentPolicy,
            );
        }

        $volume = fn (string $key): ?int => transform(data_get($this->post->meta, "audio.{$key}"), fn (mixed $value): int => (int) $value);

        return (string) json_encode(array_filter([
            'audio_id' => (string) $audioId,
            'audio_volume' => $volume('audio_volume'),
            'video_volume' => $volume('video_volume'),
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * Instagram reads `collaborators` as a JSON array of usernames. Stories and
     * carousel children take none.
     *
     * @return array{collaborators?: string}
     */
    private function collaboratorsParam(): array
    {
        return $this->jsonListParam('collaborators', PostPlatformMetaRules::instagramCollaborators(
            (array) data_get($this->post->meta, 'collaborators', []),
        ));
    }

    /**
     * A Reel's cover: the image the user uploaded when they picked the Reel
     * type (Instagram takes `cover_url` on Reels only and prefers it over
     * `thumb_offset`), else the picked frame as its time, which Instagram
     * shows exactly (the frame's screenshot is for YouTube). An image that
     * cannot be made a JPEG falls back to the frame rather than failing.
     *
     * @return array{cover_url?: string, thumb_offset?: int}
     */
    private function reelCoverParam(MediaItem $media): array
    {
        $cover = $media->cover();

        if (blank($cover)) {
            return $this->thumbOffsetParam($media);
        }

        if ($media->coverSource() === CoverSource::Frame) {
            return $this->thumbOffsetParam($media);
        }

        if (! $this->post->content_type?->supportsCustomVideoCover()) {
            return $this->thumbOffsetParam($media);
        }

        try {
            return ['cover_url' => $this->coverUrl($cover)];
        } catch (InstagramPublishException $exception) {
            Log::warning('Instagram Reel cover could not be prepared; publishing with the picked frame', [
                'post_id' => $this->post->id,
                'error' => $exception->getMessage(),
            ]);

            return $this->thumbOffsetParam($media);
        }
    }

    /**
     * Instagram fetches a Reel cover only as a JPEG of up to 8 MB, so any
     * other image is re-encoded first.
     */
    private function coverUrl(MediaItem $cover): string
    {
        if ($cover->mime_type !== self::COVER_MIME_TYPE) {
            return $this->hostAsJpeg($cover->url, Platform::Instagram, self::COVER_MAX_BYTES);
        }

        if (blank($cover->size)) {
            return $this->hostAsJpeg($cover->url, Platform::Instagram, self::COVER_MAX_BYTES);
        }

        if ($cover->size > self::COVER_MAX_BYTES) {
            return $this->hostAsJpeg($cover->url, Platform::Instagram, self::COVER_MAX_BYTES);
        }

        return $cover->url;
    }

    /**
     * @return array{thumb_offset?: int}
     */
    private function thumbOffsetParam(MediaItem $media): array
    {
        $offset = $media->coverOffsetMs();

        return $offset === null ? [] : ['thumb_offset' => $offset];
    }

    /**
     * @param  list<string>  $childContainers
     * @param  list<string>  $processingChildContainers
     */
    private function finishCarousel(string $instagramId, string $accessToken, ?string $content, array $childContainers, array $processingChildContainers): array
    {
        $workflow = [
            'stage' => self::WORKFLOW_CAROUSEL_CHILDREN,
            'child_container_ids' => $childContainers,
            'processing_child_container_ids' => $processingChildContainers,
        ];

        foreach ($processingChildContainers as $childId) {
            $this->waitForMediaProcessing($childId, $accessToken, $workflow);
        }

        $carouselId = $this->createContainer($instagramId, [
            'media_type' => 'CAROUSEL',
            'caption' => $content,
            'children' => implode(',', $childContainers),
            'access_token' => $accessToken,
            ...$this->sharedOptions(),
            ...$this->collaboratorsParam(),
        ], 'carousel container');

        return $this->finishContainer($instagramId, $accessToken, $carouselId);
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function resumeWorkflow(string $instagramId, string $accessToken, ?string $content, array $workflow): array
    {
        $mediaId = $this->stringId(data_get($workflow, 'media_id'));

        if ($mediaId !== null) {
            return $this->publishedMedia($mediaId, $accessToken);
        }

        $stage = data_get($workflow, 'stage');

        if ($stage === PublishCheckpoint::WORKFLOW_FINAL_CONTAINER) {
            $containerId = $this->stringId(data_get($workflow, 'container_id'));

            if ($containerId !== null) {
                return $this->finishContainer($instagramId, $accessToken, $containerId, PublishCheckpoint::containerPublishMayBeSent($workflow));
            }
        }

        if ($stage === self::WORKFLOW_CAROUSEL_CHILDREN) {
            $children = $this->stringList(data_get($workflow, 'child_container_ids'));
            $processingChildren = $this->stringList(data_get($workflow, 'processing_child_container_ids', []));

            if ($children !== null && $children !== [] && $processingChildren !== null) {
                return $this->finishCarousel(
                    $instagramId,
                    $accessToken,
                    $content,
                    $children,
                    $processingChildren,
                );
            }
        }

        throw new InstagramPublishException(
            userMessage: 'Instagram publish state is invalid and cannot be resumed.',
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * A container is marked not sent while it processes. A resumed one whose
     * publish may have gone out (marked sent, or checkpointed before the mark)
     * is marked sent while its status is read, so a wait that runs out never unlocks it.
     */
    private function finishContainer(string $instagramId, string $accessToken, string $containerId, bool $publishMayBeSent = false): array
    {
        $workflow = [
            'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER,
            'container_id' => $containerId,
            PublishCheckpoint::PUBLISH_SENT => false,
        ];

        $status = $this->waitForMediaProcessing($containerId, $accessToken, PublishCheckpoint::markedSent($workflow, $publishMayBeSent));

        if ($status === ContainerStatus::Published) {
            return $this->alreadyPublishedContainer($containerId);
        }

        return $this->publishContainer($instagramId, $accessToken, $containerId, $workflow);
    }

    /**
     * The workflow is marked sent before media_publish goes out and keeps the
     * mark until Instagram answers: a documented refusal, a rate limit, or the
     * media not being ready yet, drops it.
     *
     * @param  array<string, mixed>  $workflow
     */
    private function publishContainer(string $instagramId, string $accessToken, string $containerId, array $workflow): array
    {
        $sentWorkflow = PublishCheckpoint::markedSent($workflow);
        $this->rememberWorkflow($sentWorkflow);

        $publishResponse = $this->sendGraphRequest(
            fn (): Response => $this->socialHttp()->post("{$this->baseUrl}/{$instagramId}/media_publish", [
                'creation_id' => $containerId,
                'access_token' => $accessToken,
            ]),
            $containerId,
            $sentWorkflow,
        );

        if ($publishResponse->failed()) {
            Log::error('Instagram publish failed', [
                'status' => $publishResponse->status(),
                'body' => $this->redactResponseBody($publishResponse->body()),
            ]);

            if (InstagramPublishException::isMediaNotReady($publishResponse)) {
                $this->rememberWorkflow($workflow);

                throw $this->pendingContainerException($containerId, $workflow, $publishResponse->status());
            }

            if ($this->publishMayHaveGoneOut($publishResponse)) {
                throw $this->pendingContainerException($containerId, $sentWorkflow, $publishResponse->status());
            }

            $this->rememberWorkflow($workflow);
            $this->handleChannelApiError($publishResponse);
        }

        $mediaId = $this->stringId($publishResponse->json('id'));

        if (blank($mediaId)) {
            throw $this->pendingContainerException($containerId, $sentWorkflow, $publishResponse->status());
        }

        $this->rememberWorkflow([...$sentWorkflow, 'media_id' => $mediaId]);

        return $this->publishedMedia($mediaId, $accessToken);
    }

    /**
     * A rate limit is Instagram refusing the request, not an unanswered send,
     * so it waits for a limit retry instead of being kept as maybe sent.
     */
    private function publishMayHaveGoneOut(Response $response): bool
    {
        if (GraphError::isRateLimit($response) || InstagramPublishException::isDocumentedRejection($response)) {
            return false;
        }

        return GraphError::isTransientFailure($response);
    }

    protected function cropFailureException(string $message): SocialPublishException
    {
        return new InstagramPublishException(
            userMessage: $message,
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function waitForMediaProcessing(string $containerId, string $accessToken, array $workflow): ContainerStatus
    {
        $statusResponse = $this->sendGraphRequest(
            fn (): Response => $this->socialHttp()->get("{$this->baseUrl}/{$containerId}", [
                'fields' => 'status_code,status',
                'access_token' => $accessToken,
            ]),
            $containerId,
            $workflow,
        );

        if ($statusResponse->failed()) {
            if (! GraphError::isTransientFailure($statusResponse)) {
                $this->handleApiError($statusResponse);
            }

            throw $this->pendingContainerException($containerId, $workflow, $statusResponse->status());
        }

        $statusCode = (string) $statusResponse->json('status_code');
        $status = ContainerStatus::tryFrom($statusCode);

        if ($status?->isReady()) {
            return $status;
        }

        if ($status === ContainerStatus::Error) {
            $this->rememberNotPublished($workflow);

            throw $this->mediaProcessingFailedException($statusResponse);
        }

        if ($status === ContainerStatus::Expired) {
            $this->rememberNotPublished($workflow);

            throw new InstagramPublishException(
                userMessage: 'Media container expired. Please try again in a few minutes.',
                category: ErrorCategory::ServerError,
                rawResponse: $this->redactResponseBody($statusResponse->body()),
            );
        }

        throw $this->pendingContainerException(
            $containerId,
            $workflow,
            statusCode: filled($statusCode) ? $statusCode : null,
        );
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function rememberNotPublished(array $workflow): void
    {
        transform(PublishCheckpoint::notPublishedFinalContainer($workflow), $this->rememberWorkflow(...));
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function rememberWorkflow(array $workflow): void
    {
        $this->post->writePublication([
            'error_context' => [
                ...($this->post->error_context ?? []),
                PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow,
            ],
        ]);
    }

    /**
     * @return array{id: string, url: string|null}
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

        return [
            'id' => $mediaId,
            'url' => $this->stringId($permalinkResponse->json('permalink')),
        ];
    }

    /**
     * The container node has no published media id. Listing /media or /stories
     * and taking data.0 can bind a different post from the same account, so
     * keep the container id until media_publish has checkpointed a media_id.
     *
     * @return array{id: string, url: null, container_id_only: true}
     */
    private function alreadyPublishedContainer(string $containerId): array
    {
        return [
            'id' => $containerId,
            'url' => null,
            'container_id_only' => true,
        ];
    }

    /**
     * @param  Closure(): Response  $request
     * @param  array<string, mixed>|null  $workflow
     */
    private function sendGraphRequest(Closure $request, ?string $containerId = null, ?array $workflow = null): Response
    {
        try {
            return $request();
        } catch (ConnectionException $e) {
            if ($containerId !== null && $workflow !== null) {
                throw $this->pendingContainerException($containerId, $workflow);
            }

            throw new PlatformUnavailableException(
                message: "Instagram API unreachable: {$e->getMessage()}",
                retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
                maxRetries: self::STATUS_MAX_RETRIES,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $workflow
     */
    private function pendingContainerException(string $containerId, array $workflow, ?int $httpStatus = null, ?string $statusCode = null): PlatformUnavailableException
    {
        $context = [PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow];

        if (is_string($statusCode) && $statusCode !== '') {
            $context[PublishCheckpoint::INSTAGRAM_STATUS] = $statusCode;
        }

        return new PlatformUnavailableException(
            message: "Instagram is still processing container {$containerId}",
            httpStatus: $httpStatus,
            context: $context,
            retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
            maxRetries: self::STATUS_MAX_RETRIES,
        );
    }

    private function mediaProcessingFailedException(Response $response): InstagramPublishException
    {
        $body = $this->redactResponseBody($response->body());
        $status = $response->json('status');

        Log::error('Instagram media processing failed', [
            'status_code' => $response->json('status_code'),
            'status' => $status,
            'body' => $body,
        ]);

        return InstagramPublishException::fromContainerStatus($status, $body);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function createContainer(string $instagramId, array $parameters, string $label): string
    {
        $response = $this->sendGraphRequest(
            fn (): Response => $this->socialHttp()->post("{$this->baseUrl}/{$instagramId}/media", $parameters),
        );

        if ($response->failed()) {
            Log::error("Instagram {$label} creation failed", [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            $this->failContainerCreation($response, $label);
        }

        return $this->requireGraphId(
            $response->json('id'),
            "Instagram {$label} creation failed: No container ID returned",
        );
    }

    private function failContainerCreation(Response $response, string $label): never
    {
        if (! InstagramPublishException::isDocumentedRejection($response) && GraphError::isTransientFailure($response)) {
            throw new PlatformUnavailableException(
                message: "Instagram {$label} creation failed transiently",
                httpStatus: $response->status(),
                retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
                maxRetries: self::STATUS_MAX_RETRIES,
            );
        }

        $this->handleChannelApiError($response);
    }

    private function requireGraphId(mixed $id, string $missingMessage): string
    {
        $resolved = $this->stringId($id);

        if ($resolved === null) {
            throw new InstagramPublishException(
                userMessage: $missingMessage,
                category: ErrorCategory::ServerError,
            );
        }

        return $resolved;
    }

    private function stringId(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>|null
     */
    private function stringList(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        return array_values(array_filter(
            $values,
            fn (mixed $value): bool => $this->stringId($value) !== null,
        ));
    }

    private function handleApiError(Response $response): never
    {
        throw InstagramPublishException::fromApiResponse($response);
    }

    private function handleChannelApiError(Response $response): never
    {
        throw InstagramPublishException::fromChannelObjectResponse($response);
    }
}
