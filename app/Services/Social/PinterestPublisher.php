<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Dto\MediaItem;
use App\Enums\Media\Type as MediaType;
use App\Enums\Pinterest\MediaUploadStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\PinterestMediaNotFoundException;
use App\Exceptions\Social\PinterestPublishException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\Concerns\HasSocialHttpClient;
use App\Support\Social\MediaDownload;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\PublishContentValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class PinterestPublisher
{
    use HasSocialHttpClient;

    /**
     * Pinterest sometimes refuses a pin with code 1 ("Sorry! This site
     * doesn't allow you to save Pins.") and accepts the same pin minutes
     * later. Each retry runs the publish again; a video Pin keeps its upload.
     * The refusal counts its retries apart from a video's processing wait, so a
     * long wait never uses them up.
     */
    private const array REFUSED_PIN_RETRY_LADDER_SECONDS = [120, 120, 120, 120, 120];

    private const int MEDIA_PROCESSING_POLLS = 30;

    private const int MEDIA_PROCESSING_POLL_SECONDS = 3;

    private const int MEDIA_PROCESSING_WAIT_SECONDS = 90;

    private const int RESUMED_STATUS_POLLS = 1;

    private const int STATUS_RETRY_DELAY_SECONDS = 60;

    private const int STATUS_MAX_RETRIES = 120;

    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('trypost.platforms.pinterest.api');
    }

    public function publish(Post $post): array
    {
        PublishContentValidator::validate($post);

        if (PublishCheckpoint::pinterestPinIsUnconfirmed($post->error_context)) {
            throw PinterestPublishException::unconfirmedPin();
        }

        $account = $post->socialAccount;

        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $content = app(ContentSanitizer::class)->forPost($post);

        return match ($post->content_type) {
            ContentType::PinterestPin => $this->publishImagePin($post, $content),
            ContentType::PinterestVideoPin => $this->publishVideoPin($post, $content),
            ContentType::PinterestCarousel => $this->publishCarousel($post, $content),
            default => throw new PinterestPublishException(
                userMessage: "Unsupported content type: {$post->content_type->value}",
                category: ErrorCategory::ContentPolicy,
            ),
        };
    }

    /**
     * Apply pin description from the shared post caption, plus optional title/link from meta.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyPinTextFields(array $payload, Post $post, ?string $content): array
    {
        if (filled($content)) {
            $payload['description'] = mb_substr($content, 0, 800);
        }

        if (filled(data_get($post->meta, 'title'))) {
            $payload['title'] = mb_substr((string) data_get($post->meta, 'title'), 0, 100);
        }

        if (filled(data_get($post->meta, 'link'))) {
            $payload['link'] = data_get($post->meta, 'link');
        }

        return $payload;
    }

    private function resolveBoardId(Post $post): string
    {
        $boardId = data_get($post->meta, 'board_id')
            ?? data_get($post->socialAccount->meta, 'default_board_id');

        if (! filled($boardId)) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest board_id is required',
                category: ErrorCategory::ContentPolicy,
            );
        }

        return (string) $boardId;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{id: mixed, url: string}
     */
    private function createPin(Post $post, SocialAccount $account, array $payload, string $failureLogMessage): array
    {
        $context = $post->error_context ?? [];

        $post->writePublication(['error_context' => [...$context, PublishCheckpoint::PINTEREST_PIN_PENDING => true]]);

        try {
            $response = $this->socialHttp()->withToken($account->access_token)
                ->post("{$this->baseUrl}/pins", $payload);
        } catch (ConnectionException) {
            throw PinterestPublishException::unconfirmedPin();
        }

        if ($response->serverError()) {
            Log::error($failureLogMessage, [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            throw PinterestPublishException::unconfirmedPin($response->body());
        }

        if ($response->failed()) {
            $post->writePublication(['error_context' => $context]);
        }

        if ($this->isRefusedPin($response)) {
            throw new PlatformUnavailableException(
                "Pinterest refused the pin for now: {$response->body()}",
                $response->status(),
                failure: PinterestPublishException::refused($response),
                retryLadderSeconds: self::REFUSED_PIN_RETRY_LADDER_SECONDS,
            );
        }

        if ($response->successful()) {
            $pinId = data_get($response->json(), 'id');

            return [
                'id' => $pinId,
                'url' => "https://pinterest.com/pin/{$pinId}",
            ];
        }

        Log::error($failureLogMessage, [
            'status' => $response->status(),
            'body' => $this->redactResponseBody($response->body()),
        ]);

        $this->handleApiError($response);
    }

    private function isRefusedPin(Response $response): bool
    {
        if (! $response->badRequest()) {
            return false;
        }

        return (int) $response->json('code') === 1;
    }

    private function publishImagePin(Post $post, ?string $content): array
    {
        $account = $post->socialAccount;
        $media = $post->mediaItems->first();

        if (! $media) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest requires at least one image',
                category: ErrorCategory::MediaFormat,
            );
        }

        $boardId = $this->resolveBoardId($post);

        $tempFile = $this->downloadMedia($media, 'pin_image_');

        try {
            $detectedMime = File::mimeType($tempFile) ?: '';
            if (MediaType::classify($detectedMime) === MediaType::Image && ! MediaType::isGif($detectedMime)) {
                $optimizer = app(MediaOptimizer::class);
                $optimizedPath = $optimizer->optimizeImage($tempFile, Platform::Pinterest);
                File::delete($tempFile);
                $tempFile = $optimizedPath;
            }

            $imageBase64 = base64_encode(file_get_contents($tempFile));
        } finally {
            File::delete($tempFile);
        }

        $payload = $this->applyPinTextFields([
            'board_id' => $boardId,
            'media_source' => [
                'source_type' => 'image_base64',
                'content_type' => 'image/jpeg',
                'data' => $imageBase64,
            ],
        ], $post, $content);

        $alt = $post->mediaItems->first(fn ($m) => $m->isImage())?->altTextFor(Platform::Pinterest);

        if ($alt !== null) {
            $payload['alt_text'] = $alt;
        }

        return $this->createPin($post, $account, $payload, 'Pinterest pin creation failed');
    }

    private function publishVideoPin(Post $post, ?string $content): array
    {
        $account = $post->socialAccount;
        $media = $post->mediaItems->first();

        if (! $media) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest requires a video',
                category: ErrorCategory::MediaFormat,
            );
        }

        $boardId = $this->resolveBoardId($post);
        $mediaId = $this->processedMediaId($post, $media);

        $payload = $this->applyPinTextFields([
            'board_id' => $boardId,
            'media_source' => [
                'source_type' => 'video_id',
                'media_id' => $mediaId,
            ],
        ], $post, $content);

        $payload['media_source']['cover_image_key_frame_time'] = (int) round(($media->coverOffsetMs() ?? 0) / 1000);

        return $this->createPin($post, $account, $payload, 'Pinterest video pin creation failed');
    }

    private function processedMediaId(Post $post, MediaItem $media): string
    {
        $key = PublishCheckpoint::pinterestMediaKey($media->id, $media->url);
        $resumedMediaId = $this->resumedMediaId($post, $key);

        if (filled($resumedMediaId)) {
            return $resumedMediaId;
        }

        $tempFile = $this->downloadMedia($media, 'pin_video_');

        try {
            $mediaId = $this->uploadVideo($post->socialAccount, $tempFile, basename($media->url));
        } finally {
            File::delete($tempFile);
        }

        $this->rememberWorkflow($post, $key, $mediaId);
        $this->waitForMediaProcessing($post, $key, $mediaId, self::MEDIA_PROCESSING_POLLS);

        return $mediaId;
    }

    /**
     * An upload Pinterest no longer has is forgotten, so the video is uploaded
     * again.
     */
    private function resumedMediaId(Post $post, string $key): ?string
    {
        $workflow = PublishCheckpoint::pinterestWorkflow($post->error_context);
        $mediaId = data_get($workflow, 'media_id');

        if (data_get($workflow, 'key') !== $key) {
            return null;
        }

        if (! is_string($mediaId) || blank($mediaId)) {
            return null;
        }

        try {
            $this->waitForMediaProcessing($post, $key, $mediaId, self::RESUMED_STATUS_POLLS);
        } catch (PinterestMediaNotFoundException) {
            $this->forgetWorkflow($post);

            return null;
        }

        return $mediaId;
    }

    /**
     * Registers the video with Pinterest and sends the file to the upload URL
     * it returns, giving back the media id the pin is created with.
     */
    private function uploadVideo(SocialAccount $account, string $tempFile, string $filename): string
    {
        $registerResponse = $this->socialHttp()->withToken($account->access_token)
            ->post("{$this->baseUrl}/media", ['media_type' => 'video']);

        if ($registerResponse->failed()) {
            Log::error('Pinterest media registration failed', [
                'status' => $registerResponse->status(),
                'body' => $this->redactResponseBody($registerResponse->body()),
            ]);
            $this->handleApiError($registerResponse);
        }

        $mediaId = data_get($registerResponse->json(), 'media_id');
        $uploadUrl = data_get($registerResponse->json(), 'upload_url');

        if (blank($mediaId)) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest media registration failed: no media ID returned',
                category: ErrorCategory::ServerError,
            );
        }

        if (blank($uploadUrl)) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest did not return upload URL',
                category: ErrorCategory::ServerError,
            );
        }

        $videoStream = fopen($tempFile, 'r');

        if ($videoStream === false) {
            throw new PinterestPublishException(
                userMessage: 'Failed to read video file',
                category: ErrorCategory::ServerError,
            );
        }

        try {
            $uploadResponse = Http::attach('file', $videoStream, $filename)
                ->timeout(600)
                ->post($uploadUrl, data_get($registerResponse->json(), 'upload_parameters', []));
        } finally {
            if (is_resource($videoStream)) {
                fclose($videoStream);
            }
        }

        if ($uploadResponse->failed()) {
            $this->handleApiError($uploadResponse);
        }

        return (string) $mediaId;
    }

    private function downloadMedia(MediaItem $media, string $prefix): string
    {
        $tempFile = MediaDownload::toTempFile($media->url, $prefix);

        if (blank($tempFile)) {
            throw new PinterestPublishException(
                userMessage: __('posts.errors.media_unavailable', ['platform' => Platform::Pinterest->label()]),
                category: ErrorCategory::ServerError,
            );
        }

        return $tempFile;
    }

    private function publishCarousel(Post $post, ?string $content): array
    {
        $account = $post->socialAccount;
        $medias = $post->mediaItems;

        if ($medias->count() < 2 || $medias->count() > 5) {
            throw new PinterestPublishException(
                userMessage: 'Pinterest carousel requires 2-5 images',
                category: ErrorCategory::MediaFormat,
            );
        }

        $items = $medias->map(fn ($media) => [
            'url' => $media->url,
        ])->toArray();

        $payload = $this->applyPinTextFields([
            'board_id' => $this->resolveBoardId($post),
            'media_source' => [
                'source_type' => 'multiple_image_urls',
                'items' => $items,
            ],
        ], $post, $content);

        return $this->createPin($post, $account, $payload, 'Pinterest carousel creation failed');
    }

    /**
     * Pinterest processes a video after the upload, which takes minutes for a
     * large one. Past a short wait in this job, the job is released and
     * resumes on the same upload once a minute, never a new one. The wait in
     * the job is bounded in time too, since a hanging read can take two minutes.
     */
    private function waitForMediaProcessing(Post $post, string $key, string $mediaId, int $statusPolls): void
    {
        $deadline = now()->addSeconds(self::MEDIA_PROCESSING_WAIT_SECONDS);

        for ($poll = 0; $poll < $statusPolls; $poll++) {
            if ($poll > 0) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    break;
                }

                Sleep::for(self::MEDIA_PROCESSING_POLL_SECONDS)->seconds();
            }

            if ($this->mediaStatus($post, $mediaId) === MediaUploadStatus::Succeeded) {
                return;
            }
        }

        throw $this->pendingMedia($key, $mediaId);
    }

    /**
     * A lost connection, a rate limit or a server error reads as still
     * processing, so the wait goes on with the upload checkpointed.
     */
    private function mediaStatus(Post $post, string $mediaId): ?MediaUploadStatus
    {
        try {
            $response = $this->socialHttp()->withToken($post->socialAccount->access_token)
                ->get("{$this->baseUrl}/media/{$mediaId}");
        } catch (ConnectionException) {
            return null;
        }

        if ($response->tooManyRequests() || $response->serverError()) {
            return null;
        }

        if ($response->notFound()) {
            throw PinterestMediaNotFoundException::fromApiResponse($response);
        }

        if (PinterestPublishException::isConfirmedDeadToken($response)) {
            $this->handleApiError($response);
        }

        if ($response->failed()) {
            throw PinterestPublishException::mediaStatusRefused($response);
        }

        $status = MediaUploadStatus::tryFrom((string) $response->json('status'));

        if ($status === MediaUploadStatus::Failed) {
            $this->forgetWorkflow($post);

            throw PinterestPublishException::fromProcessingStatus(MediaUploadStatus::Failed->value, $response->body());
        }

        return $status;
    }

    private function pendingMedia(string $key, string $mediaId): PlatformUnavailableException
    {
        return new PlatformUnavailableException(
            message: "Pinterest is still processing media {$mediaId}",
            context: [PublishCheckpoint::PINTEREST_WORKFLOW => $this->workflow($key, $mediaId)],
            retryDelaySeconds: self::STATUS_RETRY_DELAY_SECONDS,
            maxRetries: self::STATUS_MAX_RETRIES,
            failure: new PinterestPublishException(
                userMessage: 'Pinterest took too long to process the video. Try again.',
                category: ErrorCategory::ServerError,
            ),
        );
    }

    /**
     * @return array{key: string, media_id: string}
     */
    private function workflow(string $key, string $mediaId): array
    {
        return ['key' => $key, 'media_id' => $mediaId];
    }

    private function rememberWorkflow(Post $post, string $key, string $mediaId): void
    {
        $post->writePublication([
            'error_context' => [...($post->error_context ?? []), PublishCheckpoint::PINTEREST_WORKFLOW => $this->workflow($key, $mediaId)],
        ]);
    }

    private function forgetWorkflow(Post $post): void
    {
        $context = $post->error_context ?? [];

        if (! Arr::has($context, PublishCheckpoint::PINTEREST_WORKFLOW)) {
            return;
        }

        $post->writePublication(['error_context' => Arr::except($context, PublishCheckpoint::PINTEREST_WORKFLOW)]);
    }

    /**
     * Get user's boards for board selection (follows Pinterest bookmark pagination
     * until the API stops returning a bookmark).
     *
     * @return array{boards: list<array<string, mixed>>, truncated: bool}
     */
    public function getBoards(SocialAccount $account): array
    {
        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $boards = [];
        $bookmark = null;
        $pages = 0;
        $truncated = false;
        // Absurd ceiling only — normal accounts exit when bookmark is blank.
        $maxPages = 1000;

        while (true) {
            $pages++;

            if ($pages > $maxPages) {
                Log::warning('Pinterest get boards hit safety page cap', [
                    'account_id' => $account->id,
                    'pages' => $pages,
                    'boards' => count($boards),
                ]);
                $truncated = true;

                break;
            }

            $query = ['page_size' => 100];

            if (filled($bookmark)) {
                $query['bookmark'] = $bookmark;
            }

            $response = $this->socialHttp()->withToken($account->access_token)
                ->get($this->baseUrl.'/boards', $query);

            if ($response->failed()) {
                Log::error('Pinterest get boards failed', ['body' => $this->redactResponseBody($response->body())]);
                $this->handleApiError($response);
            }

            $payload = $response->json() ?? [];
            $items = data_get($payload, 'items', []);

            if (is_array($items) && $items !== []) {
                array_push($boards, ...$items);
            }

            $nextBookmark = data_get($payload, 'bookmark');

            if (blank($nextBookmark)) {
                break;
            }

            if ($nextBookmark === $bookmark) {
                Log::warning('Pinterest get boards returned a repeated bookmark', [
                    'account_id' => $account->id,
                    'pages' => $pages,
                    'boards' => count($boards),
                ]);
                $truncated = true;

                break;
            }

            $bookmark = $nextBookmark;
        }

        return [
            'boards' => $boards,
            'truncated' => $truncated,
        ];
    }

    /**
     * Create a board owned by the account (POST /boards, scope boards:write).
     *
     * @return array<string, mixed>
     */
    public function createBoard(SocialAccount $account, string $name): array
    {
        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $response = $this->socialHttp()->withToken($account->access_token)
            ->post($this->baseUrl.'/boards', ['name' => $name]);

        if ($response->failed()) {
            Log::error('Pinterest create board failed', [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);
            $this->handleApiError($response);
        }

        return $response->json() ?? [];
    }

    private function handleApiError(Response $response): never
    {
        throw PinterestPublishException::fromApiResponse($response);
    }
}
