<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Dto\MediaItem;
use App\Dto\Post\ThreadSegmentToPublish;
use App\Enums\Media\Type as MediaType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\BlueskyPublishException;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Http\SafeHttpFetcher;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\Concerns\HasSocialHttpClient;
use App\Services\Social\Concerns\PublishesThreads;
use App\Services\Social\LinkCard\LinkCardFetcher;
use App\Services\Social\LinkCard\LinkCardMetadata;
use App\Support\Social\MediaDownload;
use App\Support\Social\PublishContentValidator;
use App\Support\Social\ThreadProgress;
use App\Support\UrlDetector;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

class BlueskyPublisher
{
    use HasSocialHttpClient;
    use PublishesThreads;

    /** Short timeout for the card thumbnail download (attacker-influenceable og:image, not a large media upload). */
    private const THUMB_DOWNLOAD_TIMEOUT = 15;

    /** Re-upload a transiently-failing transcode this many times before giving up. */
    private const VIDEO_UPLOAD_ATTEMPTS = 3;

    /** Poll getJobStatus up to this many times before timing out. */
    private const VIDEO_POLL_MAX_ATTEMPTS = 150;

    /** Wall-clock budget (seconds) for the whole upload+poll+retry flow before media preparation fails. */
    private const VIDEO_PROCESSING_BUDGET = 420;

    /** The app.bsky.richtext.facet lexicon limits a tag in both; a longer one refuses the whole record. */
    private const MAX_TAG_GRAPHEMES = 64;

    private const MAX_TAG_BYTES = 640;

    /** A link written without its scheme (medium.com/@name), told apart from a handle or tag before a slash. */
    private const BARE_LINK_PATTERN = '/(?<![\p{L}\p{N}@#＃._-])(?:[a-z0-9-]+\.)+[a-z]{2,}[\/?#]\S*/iu';

    /**
     * `@` after a letter or digit, or after one and `_`, `+` or `-`, belongs to an email address. Scripts written
     * without spaces are left out, so a mention glued to Japanese text still counts. The closing lookahead refuses
     * the user part of a fediverse address (@john.me@mastodon.social).
     */
    private const MENTION_PATTERN = '/(?<![\p{Latin}\p{Cyrillic}\p{Greek}\p{N}])(?<![\p{Latin}\p{Cyrillic}\p{Greek}]\p{M})(?<![\p{L}\p{N}][_+-])'
        .'@([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?'
        .'(?!([a-zA-Z0-9.-]*[a-zA-Z0-9])?@)/u';

    /**
     * `_` and `-` join a tag, any other punctuation or an invisible separator ends it, and digits alone are not one.
     * `#` before U+FE0F or U+20E3 is the keycap emoji.
     */
    private const HASHTAG_PATTERN = '/[#＃](?![\x{FE0F}\x{20E3}])(?=[\p{Nd}_-]*[^\p{Nd}\s\p{P}\x{200B}\x{200E}\x{200F}\x{2060}\x{FEFF}])'
        .'((?:[^\s\p{P}\x{200B}\x{200E}\x{200F}\x{2060}\x{FEFF}]|[_-])+)(?<![_-])/u';

    private const JOB_STATE_COMPLETED = 'JOB_STATE_COMPLETED';

    private const JOB_STATE_FAILED = 'JOB_STATE_FAILED';

    /**
     * @param  array{uri: string, cid: string}  $parent
     * @param  array{uri: string, cid: string}  $root
     * @return array{id: string, url: string, uri: string, cid: string}
     */
    public function replyTo(SocialAccount $account, string $text, array $parent, array $root): array
    {
        return $this->publishReply($account, $account->bluesky_service, $text, collect(), $parent, $root);
    }

    public function publish(Post $post): array
    {
        PublishContentValidator::validate($post);

        $content = app(ContentSanitizer::class)->forPost($post);

        $account = $post->socialAccount;
        $service = $account->bluesky_service;

        // Refresh token if needed
        if ($account->needsProactiveTokenRefresh()) {
            app(ConnectionVerifier::class)->refreshToken($account);
        }

        $lookForLiveReply = ThreadProgress::hasPublishedRoot($post->error_context);

        return $this->publishThread(
            $post,
            ThreadProgress::hash((string) $content, $post->mediaItems),
            fn (): array => $this->publishRoot($post, $account, $service, $content),
            function (ThreadSegmentToPublish $reply, array $parent, array $root) use ($account, $service, &$lookForLiveReply): array {
                $live = $lookForLiveReply ? $this->liveReply($account, $reply->text, $parent) : null;
                $lookForLiveReply = false;

                return $live ?? $this->publishReply($account, $service, $reply->text, $reply->media, $parent, $root);
            },
        );
    }

    /**
     * A resumed thread may have posted its next reply before the response was
     * lost. Our own reply with the same text under the parent is that reply.
     *
     * @param  array<string, mixed>  $parent
     * @return array{id: string, url: string, uri: string, cid: string}|null
     */
    private function liveReply(SocialAccount $account, string $text, array $parent): ?array
    {
        try {
            $response = $this->socialHttp()->get(BlueskyLexicon::xrpc(config('trypost.platforms.bluesky.public_appview'), BlueskyLexicon::GET_POST_THREAD), [
                'uri' => (string) data_get($parent, 'uri'),
                'depth' => 1,
                'parentHeight' => 0,
            ]);
        } catch (Throwable) {
            return null;
        }

        $reply = collect($response->successful() ? (array) data_get($response->json(), 'thread.replies', []) : [])
            ->first(fn (mixed $reply): bool => data_get($reply, 'post.author.did') === $account->platform_user_id
                && data_get($reply, 'post.record.text') === $text
                && is_string(data_get($reply, 'post.uri'))
                && is_string(data_get($reply, 'post.cid')));

        if ($reply === null) {
            return null;
        }

        $postId = basename((string) data_get($reply, 'post.uri'));

        return [
            'id' => $postId,
            'url' => $this->buildPostUrl($account->username, $postId),
            'uri' => (string) data_get($reply, 'post.uri'),
            'cid' => (string) data_get($reply, 'post.cid'),
        ];
    }

    /**
     * @return array{id: string, url: string, uri: string, cid: string}
     */
    private function publishRoot(Post $post, SocialAccount $account, string $service, ?string $content): array
    {
        $medias = $post->mediaItems;
        $embed = $this->mediaEmbed($account, $service, $medias);

        // No image or video embed, so a bare link can carry a preview card.
        // Bluesky does not hydrate cards server-side: the client must attach an
        // app.bsky.embed.external built from the page's OpenGraph metadata.
        if ($embed === null && $medias->isEmpty() && $content !== null && $post->attachesLinkPreview()) {
            $embed = $this->buildExternalEmbed($post->socialAccount, $service, $content);
        }

        // Parse facets (links, mentions, hashtags) from text
        $text = $content ?? '';
        $facets = $this->parseFacets($text);

        // Create post record
        $record = [
            '$type' => BlueskyLexicon::FEED_POST,
            'text' => $text,
            'createdAt' => now()->toIso8601ZuluString(),
        ];

        if ($embed) {
            $record['embed'] = $embed;
        }

        if (! empty($facets)) {
            $record['facets'] = $facets;
        }

        return $this->createPostRecord($account, $service, $record);
    }

    /**
     * Up to four images, or else a single video. A post carries either images
     * or one video, never both: a video is only looked for when no image embed
     * was built (mirrors the official client).
     *
     * @param  Collection<int, MediaItem>  $medias
     * @return array<string, mixed>|null
     */
    private function mediaEmbed(SocialAccount $account, string $service, Collection $medias): ?array
    {
        $images = $medias->take(4)->filter(fn (MediaItem $media): bool => $media->isImage());

        if ($images->isNotEmpty()) {
            return $this->imagesEmbed($account, $service, $images);
        }

        $video = $medias->first(fn (MediaItem $media): bool => $media->isVideo());

        if (blank($video)) {
            return null;
        }

        return $this->videoEmbed($account, $service, $video);
    }

    /**
     * @param  Collection<int, MediaItem>  $images
     * @return array<string, mixed>
     */
    private function imagesEmbed(SocialAccount $account, string $service, Collection $images): array
    {
        return [
            '$type' => BlueskyLexicon::EMBED_IMAGES,
            'images' => $images->map(fn (MediaItem $image): array => [
                'alt' => $image->altTextFor(Platform::Bluesky) ?? '',
                'image' => $this->uploadImage($account, $service, $image),
                ...$this->aspectRatio($image),
            ])->values()->all(),
        ];
    }

    /**
     * Without an aspect ratio, Bluesky clients draw the image inside a default
     * frame and leave empty bands around it.
     *
     * @return array{aspectRatio?: array{width: int, height: int}}
     */
    private function aspectRatio(MediaItem $image): array
    {
        $width = $image->width() ?? 0;
        $height = $image->height() ?? 0;

        if ($width <= 0) {
            return [];
        }

        if ($height <= 0) {
            return [];
        }

        return ['aspectRatio' => ['width' => $width, 'height' => $height]];
    }

    /**
     * The video embed, with its alt text when it has one (an image's `alt` is
     * required, a video's optional).
     *
     * @return array<string, mixed>
     */
    private function videoEmbed(SocialAccount $account, string $service, MediaItem $video): array
    {
        $embed = [
            '$type' => BlueskyLexicon::EMBED_VIDEO,
            'video' => $this->uploadVideo($account, $service, $video->url, $video->mime_type) ?? throw $this->mediaUploadFailed(),
        ];

        $alt = $video->altTextFor(Platform::Bluesky);

        if (blank($alt)) {
            return $embed;
        }

        return [...$embed, 'alt' => $alt];
    }

    private function mediaUploadFailed(): BlueskyPublishException
    {
        return new BlueskyPublishException(
            userMessage: 'Media upload to Bluesky failed. Please try again.',
            category: ErrorCategory::ServerError,
        );
    }

    /**
     * A reply points at the thread's first post (root) and the post it answers
     * (parent), each as a strong ref (uri + cid).
     *
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>  $parent
     * @param  array<string, mixed>  $root
     * @return array{id: string, url: string, uri: string, cid: string}
     */
    private function publishReply(SocialAccount $account, string $service, string $text, Collection $media, array $parent, array $root): array
    {
        $record = [
            '$type' => BlueskyLexicon::FEED_POST,
            'text' => $text,
            'createdAt' => now()->toIso8601ZuluString(),
            'reply' => [
                'root' => ['uri' => (string) data_get($root, 'uri'), 'cid' => (string) data_get($root, 'cid')],
                'parent' => ['uri' => (string) data_get($parent, 'uri'), 'cid' => (string) data_get($parent, 'cid')],
            ],
        ];

        $embed = $this->mediaEmbed($account, $service, $media);

        if ($embed !== null) {
            $record['embed'] = $embed;
        }

        $facets = $this->parseFacets($text);

        if ($facets !== []) {
            $record['facets'] = $facets;
        }

        return $this->createPostRecord($account, $service, $record);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{id: string, url: string, uri: string, cid: string}
     */
    private function createPostRecord(SocialAccount $account, string $service, array $record): array
    {
        $response = $this->socialHttp()->withToken($account->access_token)
            ->post(BlueskyLexicon::xrpc($service, BlueskyLexicon::CREATE_RECORD), [
                'repo' => $account->platform_user_id,
                'collection' => BlueskyLexicon::FEED_POST,
                'record' => $record,
            ]);

        if ($response->failed()) {
            Log::error('Bluesky post failed', [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            $this->handleApiError($response);
        }

        $uri = (string) data_get($response->json(), 'uri');
        $postId = basename($uri);

        return [
            'id' => $postId,
            'url' => $this->buildPostUrl($account->username, $postId),
            'uri' => $uri,
            'cid' => (string) data_get($response->json(), 'cid'),
        ];
    }

    /**
     * Build an app.bsky.embed.external card for the first link in the text, or
     * null when there is no link, the scrape fails, or the page has no metadata.
     * The og:image is re-uploaded as the card thumb because Bluesky's `thumb`
     * only accepts a blob, never an external URL. Any failure degrades to null
     * so the post still publishes with just the link facet.
     */
    private function buildExternalEmbed(SocialAccount $account, string $service, string $content): ?array
    {
        $card = app(LinkCardFetcher::class)->fetch($content);

        if ($card === null) {
            return null;
        }

        $external = [
            'uri' => $card->uri,
            'title' => $card->title,
            'description' => $card->description,
        ];

        $thumb = $this->uploadCardThumb($account, $service, $card);

        if ($thumb !== null) {
            $external['thumb'] = $thumb;
        }

        return [
            '$type' => BlueskyLexicon::EMBED_EXTERNAL,
            'external' => $external,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadImage(SocialAccount $account, string $service, MediaItem $image): array
    {
        $tempFile = MediaDownload::toTempFile($image->url, 'bsky_blob_');

        if (blank($tempFile)) {
            throw $this->mediaUploadFailed();
        }

        $blob = $this->uploadBlob($account, $service, $tempFile, $image->mime_type);

        if (blank($blob)) {
            throw $this->mediaUploadFailed();
        }

        return $blob;
    }

    private function safeHttp(): SafeHttpFetcher
    {
        return app(SafeHttpFetcher::class);
    }

    /**
     * Download the card's og:image and upload it as a blob for the thumb.
     * Returns null (card renders without a thumbnail) when there is no image or
     * the upload fails. A JPEG hint routes it through the image optimizer, which
     * re-encodes any static image and enforces Bluesky's 1MB blob limit.
     */
    private function uploadCardThumb(SocialAccount $account, string $service, LinkCardMetadata $card): ?array
    {
        if ($card->imageUrl === null) {
            return null;
        }

        $tempFile = $this->downloadCardThumb($card->imageUrl);

        if (blank($tempFile)) {
            return null;
        }

        return $this->uploadBlob($account, $service, $tempFile, 'image/jpeg');
    }

    /**
     * Uploads the file as a blob and deletes it, or returns null when Bluesky
     * refuses it.
     */
    private function uploadBlob(SocialAccount $account, string $service, string $tempFile, string $mimeType): ?array
    {
        try {
            // Optimize images for Bluesky's 1MB limit (GIFs are passed through untouched).
            if (MediaType::classify($mimeType) === MediaType::Image && ! MediaType::isGif($mimeType)) {
                $optimizedPath = app(MediaOptimizer::class)->optimizeImage($tempFile, Platform::Bluesky);
                File::delete($tempFile);
                $tempFile = $optimizedPath;
                $mimeType = 'image/jpeg';
            }

            $stream = fopen($tempFile, 'r');

            if ($stream === false) {
                Log::error('Bluesky could not open media file for upload', ['file' => $tempFile]);

                return null;
            }

            $response = $this->socialHttp()->withToken($account->access_token)
                ->withHeaders(['Content-Type' => $mimeType])
                ->withBody($stream, $mimeType)
                ->post(BlueskyLexicon::xrpc($service, BlueskyLexicon::UPLOAD_BLOB));

            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($response->failed()) {
                Log::error('Bluesky blob upload failed', [
                    'status' => $response->status(),
                    'body' => $this->redactResponseBody($response->body()),
                ]);

                return null;
            }

            return data_get($response->json(), 'blob');
        } catch (Throwable $e) {
            Log::error('Bluesky blob upload exception', [
                'error' => $e->getMessage(),
            ]);

            return null;
        } finally {
            File::delete($tempFile);
        }
    }

    /**
     * The card thumb is an attacker-influenceable og:image, so it goes through
     * SafeHttpFetcher (SSRF guard with the address pinned, no redirects, the
     * image size cap) and any failure leaves the card without a thumbnail.
     */
    private function downloadCardThumb(string $url): ?string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'bsky_thumb_');

        if ($tempFile === false) {
            Log::error('Bluesky could not create temp file for download', ['url' => $url]);

            return null;
        }

        try {
            $safeHttp = $this->safeHttp();

            $response = $safeHttp
                ->limitTransfer($safeHttp->guardedRequest($url, followRedirects: false), MediaType::Image->maxSizeInBytes(), timeoutSeconds: self::THUMB_DOWNLOAD_TIMEOUT)
                ->sink($tempFile)
                ->get($url);

            if ($response->failed()) {
                throw new Exception("HTTP {$response->status()}");
            }

            if (File::size($tempFile) === 0) {
                throw new Exception('downloaded file is empty');
            }

            return $tempFile;
        } catch (Throwable $e) {
            Log::error('Bluesky media download failed', ['url' => $url, 'error' => $e->getMessage()]);
            File::delete($tempFile);

            return null;
        }
    }

    /**
     * Upload a video to Bluesky and return the processed blob for embedding.
     *
     * Unlike images, video does not go to the PDS via uploadBlob. It is sent to
     * the separate video service (video.bsky.app), which transcodes it and
     * stores the resulting blob on the account's PDS. The flow is:
     *   1. resolve the account's real PDS host (for the upload-token audience),
     *   2. mint two service-auth tokens — one for the video service to write
     *      the blob back to the PDS (uploadBlob), one to poll job status,
     *   3. POST the bytes to app.bsky.video.uploadVideo,
     *   4. poll app.bsky.video.getJobStatus until the blob is ready,
     *      retrying the whole upload a few times on a transient transcode failure.
     *
     * Returns null on other failures so mediaEmbed stops publication. Only a
     * link preview thumbnail may be omitted when its upload fails.
     *
     * @throws BlueskyPublishException when the account email is unconfirmed.
     */
    private function uploadVideo(SocialAccount $account, string $service, string $url, ?string $mimeType): ?array
    {
        $tempFile = MediaDownload::toTempFile($url, 'bsky_video_');

        if (blank($tempFile)) {
            return null;
        }

        try {
            $fileSize = File::size($tempFile);

            // Skip oversized files rather than burning an upload the service will reject.
            if ($fileSize > (int) config('trypost.platforms.bluesky.video_max_bytes')) {
                Log::error('Bluesky video exceeds size limit', ['url' => $url, 'size' => $fileSize]);

                return null;
            }

            $pds = app(BlueskyPdsResolver::class)->resolve($account, $service, $this->socialHttp());
            $pdsHost = parse_url($pds, PHP_URL_HOST);

            if (! is_string($pdsHost) || $pdsHost === '') {
                Log::error('Bluesky could not resolve PDS host for video upload', ['did' => $account->platform_user_id]);

                return null;
            }

            // Two service-auth tokens, minted once (valid 30 min) and reused
            // across retries:
            //   - upload: lets the video service write the blob back to the
            //     user's PDS, so its audience is the PDS itself;
            //   - status: lets us poll the video service for the transcode job.
            $uploadToken = $this->getServiceAuth($account, $pds, "did:web:{$pdsHost}", BlueskyLexicon::UPLOAD_BLOB);
            $statusToken = $this->getServiceAuth($account, $pds, (string) config('trypost.platforms.bluesky.video_service_did'), BlueskyLexicon::VIDEO_GET_JOB_STATUS);

            if ($uploadToken === null || $statusToken === null) {
                return null;
            }

            // Bound the whole upload+poll+retry flow to a wall-clock budget that
            // stays under the queue job timeout: a stuck transcode must give up
            // and fail publication instead of running the worker to its timeout.
            $deadline = now()->addSeconds(self::VIDEO_PROCESSING_BUDGET);

            // The transcoder occasionally fails a job transiently
            // (JOB_STATE_FAILED "Failed to process video") even for valid input.
            // Re-uploading starts a fresh job, so retry until the budget runs out.
            for ($attempt = 1; $attempt <= self::VIDEO_UPLOAD_ATTEMPTS && now()->lessThan($deadline); $attempt++) {
                $blob = $this->attemptVideoUpload($account, $uploadToken, $statusToken, $tempFile, $mimeType, $deadline);

                if ($blob !== null) {
                    return $blob;
                }

                if ($attempt < self::VIDEO_UPLOAD_ATTEMPTS) {
                    Log::warning('Bluesky video upload attempt failed, retrying', [
                        'attempt' => $attempt,
                        'url' => $url,
                    ]);
                }
            }

            return null;
        } catch (BlueskyPublishException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Bluesky video upload exception', [
                'error' => $e->getMessage(),
                'url' => $url,
            ]);

            return null;
        } finally {
            File::delete($tempFile);
        }
    }

    /**
     * A single upload-and-poll attempt against the video service. Returns the
     * processed blob, or null if this attempt failed (so the caller can retry).
     */
    private function attemptVideoUpload(SocialAccount $account, string $uploadToken, string $statusToken, string $tempFile, ?string $mimeType, CarbonInterface $deadline): ?array
    {
        $stream = fopen($tempFile, 'r');

        if ($stream === false) {
            Log::error('Bluesky could not open video file for upload', ['file' => $tempFile]);

            return null;
        }

        [$contentType, $extension] = $this->videoUploadFormat($mimeType);
        $videoService = config('trypost.platforms.bluesky.video_service');
        $name = bin2hex(random_bytes(8)).'.'.$extension;
        $uploadUrl = BlueskyLexicon::xrpc($videoService, BlueskyLexicon::VIDEO_UPLOAD)
            .'?did='.rawurlencode($account->platform_user_id).'&name='.rawurlencode($name);

        $response = $this->socialHttp()->withToken($uploadToken)
            ->withHeaders(['Content-Type' => $contentType])
            ->withBody($stream, $contentType)
            ->post($uploadUrl);

        if (is_resource($stream)) {
            fclose($stream);
        }

        // A re-upload of identical bytes returns 409 with the already-finished
        // job, whose blob we can embed directly.
        if ($response->failed() && $response->status() !== 409) {
            if (BlueskyPublishException::isEmailUnconfirmed($response)) {
                throw BlueskyPublishException::fromApiResponse($response);
            }

            Log::error('Bluesky video upload failed', [
                'status' => $response->status(),
                'body' => $this->redactResponseBody($response->body()),
            ]);

            return null;
        }

        $jobStatus = $this->unwrapJobStatus($response->json());

        if ($blob = data_get($jobStatus, 'blob')) {
            return $blob;
        }

        $jobId = data_get($jobStatus, 'jobId');

        if (! is_string($jobId) || $jobId === '') {
            Log::error('Bluesky video upload returned no jobId', [
                'body' => $this->redactResponseBody($response->body()),
            ]);

            return null;
        }

        return $this->pollVideoJob($statusToken, $jobId, $deadline);
    }

    /**
     * Poll the video service until the transcode job finishes, then return its
     * blob. Returns null if the job fails or never completes within the shared
     * deadline. The status token is minted by the caller and reused per poll.
     */
    private function pollVideoJob(string $statusToken, string $jobId, CarbonInterface $deadline): ?array
    {
        $statusUrl = BlueskyLexicon::xrpc(config('trypost.platforms.bluesky.video_service'), BlueskyLexicon::VIDEO_GET_JOB_STATUS);
        // Processing usually finishes within seconds. State is checked before
        // sleeping so an already-complete job returns at once. The attempt cap
        // and the wall-clock deadline both bound the loop.
        for ($attempt = 0; $attempt < self::VIDEO_POLL_MAX_ATTEMPTS && now()->lessThan($deadline); $attempt++) {
            $response = $this->socialHttp()->withToken($statusToken)
                ->get($statusUrl, ['jobId' => $jobId]);

            // Bail on a hard error (e.g. expired/invalid token) instead of
            // sleeping to the timeout and masking the real failure.
            if ($response->failed()) {
                Log::error('Bluesky getJobStatus failed', [
                    'jobId' => $jobId,
                    'status' => $response->status(),
                    'body' => $this->redactResponseBody($response->body()),
                ]);

                return null;
            }

            $jobStatus = $this->unwrapJobStatus($response->json());
            $state = data_get($jobStatus, 'state');

            if ($state === self::JOB_STATE_COMPLETED && ($blob = data_get($jobStatus, 'blob'))) {
                return $blob;
            }

            if ($state === self::JOB_STATE_FAILED) {
                Log::error('Bluesky video processing failed', [
                    'jobId' => $jobId,
                    'message' => data_get($jobStatus, 'message'),
                ]);

                return null;
            }

            Sleep::for($this->videoPollDelaySeconds($attempt))->seconds();
        }

        Log::error('Bluesky video processing timed out', ['jobId' => $jobId]);

        return null;
    }

    private function videoPollDelaySeconds(int $attempt): int
    {
        $initialSeconds = max(0, (int) config('trypost.platforms.bluesky.video_poll_seconds'));
        $maxSeconds = max($initialSeconds, (int) config('trypost.platforms.bluesky.video_poll_max_seconds'));
        $multiplier = 2 ** intdiv($attempt, 3);

        return min($initialSeconds * $multiplier, $maxSeconds);
    }

    /**
     * uploadVideo returns the job status at the top level, while getJobStatus
     * wraps it under a `jobStatus` key. Fall back to the top level only when the
     * key is absent (null), not when it's present-but-empty.
     */
    private function unwrapJobStatus(mixed $body): mixed
    {
        return data_get($body, 'jobStatus') ?? $body;
    }

    /**
     * Map a video mime type to the [Content-Type, file extension] the upload
     * should carry. The video service accepts MP4, MPEG, WebM and QuickTime
     * (same list as the official app) and transcodes to the MP4 blob the
     * embed lexicon stores.
     *
     * @return array{0: string, 1: string}
     */
    private function videoUploadFormat(?string $mimeType): array
    {
        return match ($mimeType) {
            'video/mpeg' => ['video/mpeg', 'mpeg'],
            'video/webm' => ['video/webm', 'webm'],
            'video/quicktime' => ['video/quicktime', 'mov'],
            default => ['video/mp4', 'mp4'],
        };
    }

    /**
     * Mint a short-lived service-auth token (com.atproto.server.getServiceAuth)
     * scoped to a single audience + method, used to authorize the video service.
     */
    private function getServiceAuth(SocialAccount $account, string $pds, string $aud, string $lxm): ?string
    {
        try {
            $response = $this->socialHttp()->withToken($account->access_token)
                ->get(BlueskyLexicon::xrpc($pds, BlueskyLexicon::GET_SERVICE_AUTH), [
                    'aud' => $aud,
                    'lxm' => $lxm,
                    'exp' => now()->addMinutes(30)->timestamp,
                ]);

            if ($response->failed()) {
                Log::error('Bluesky getServiceAuth failed', [
                    'status' => $response->status(),
                    'lxm' => $lxm,
                    'body' => $this->redactResponseBody($response->body()),
                ]);

                return null;
            }

            $token = data_get($response->json(), 'token');

            return is_string($token) && $token !== '' ? $token : null;
        } catch (Throwable $e) {
            Log::error('Bluesky getServiceAuth exception', ['error' => $e->getMessage(), 'lxm' => $lxm]);

            return null;
        }
    }

    private function parseFacets(string $text): array
    {
        $facets = [];

        // Parse URLs
        preg_match_all(
            UrlDetector::URL_PATTERN,
            $text,
            $urlMatches,
            PREG_OFFSET_CAPTURE
        );

        foreach ($urlMatches[0] as $match) {
            $url = UrlDetector::trimTrailingPunctuation($match[0]);
            $start = (int) $match[1];
            $end = $start + strlen($url);

            $facets[] = [
                'index' => [
                    'byteStart' => $start,
                    'byteEnd' => $end,
                ],
                'features' => [
                    [
                        '$type' => BlueskyLexicon::FACET_LINK,
                        'uri' => $url,
                    ],
                ],
            ];
        }

        $textOutsideLinks = $this->blankOutLinks($text);

        // Parse mentions (@handle.bsky.social)
        preg_match_all(
            self::MENTION_PATTERN,
            $textOutsideLinks,
            $mentionMatches,
            PREG_OFFSET_CAPTURE
        );

        $didCache = [];
        foreach ($mentionMatches[0] as $match) {
            $mention = $match[0];
            $handle = substr($mention, 1); // Remove @

            // A mention facet needs the target's DID, not the handle; skip it if unresolvable.
            // Cache by key (not ??) so an unresolvable handle is resolved once, not per occurrence.
            if (! array_key_exists($handle, $didCache)) {
                $didCache[$handle] = $this->resolveHandleToDid($handle);
            }
            $did = $didCache[$handle];
            if ($did === null) {
                continue;
            }

            $start = (int) $match[1];
            $end = $start + strlen($mention);

            $facets[] = [
                'index' => [
                    'byteStart' => $start,
                    'byteEnd' => $end,
                ],
                'features' => [
                    [
                        '$type' => BlueskyLexicon::FACET_MENTION,
                        'did' => $did,
                    ],
                ],
            ];
        }

        // Parse hashtags (#tag)
        preg_match_all(
            self::HASHTAG_PATTERN,
            $textOutsideLinks,
            $hashtagMatches,
            PREG_OFFSET_CAPTURE
        );

        foreach ($hashtagMatches[0] as $index => $match) {
            $tag = $hashtagMatches[1][$index][0];

            if (grapheme_strlen($tag) > self::MAX_TAG_GRAPHEMES || strlen($tag) > self::MAX_TAG_BYTES) {
                continue;
            }

            $start = (int) $match[1];
            $end = $start + strlen($match[0]);

            $facets[] = [
                'index' => [
                    'byteStart' => $start,
                    'byteEnd' => $end,
                ],
                'features' => [
                    [
                        '$type' => BlueskyLexicon::FACET_TAG,
                        'tag' => $tag,
                    ],
                ],
            ];
        }

        return $facets;
    }

    /**
     * Links become spaces of the same byte length, so every facet offset still points into the original text.
     */
    private function blankOutLinks(string $text): string
    {
        return (string) preg_replace_callback(
            [UrlDetector::URL_PATTERN, self::BARE_LINK_PATTERN],
            fn (array $match): string => str_repeat(' ', strlen($match[0])),
            $text,
        );
    }

    /**
     * Resolve a Bluesky handle to its DID via com.atproto.identity.resolveHandle.
     *
     * resolveHandle is a public read served by the AppView (no auth). Returns
     * null on any failure so the caller can skip the mention facet and publish
     * the @handle as plain text instead of an invalid record.
     */
    private function resolveHandleToDid(string $handle): ?string
    {
        $appView = config('trypost.platforms.bluesky.public_appview');

        try {
            $response = $this->socialHttp()->get(
                BlueskyLexicon::xrpc($appView, BlueskyLexicon::RESOLVE_HANDLE),
                ['handle' => $handle],
            );

            $did = $response->successful() ? data_get($response->json(), 'did') : null;

            return is_string($did) && str_starts_with($did, 'did:') ? $did : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function buildPostUrl(string $handle, string $postId): string
    {
        $webApp = config('trypost.platforms.bluesky.web_app');

        return "{$webApp}/profile/{$handle}/post/{$postId}";
    }

    private function handleApiError(Response $response): never
    {
        throw BlueskyPublishException::fromApiResponse($response);
    }
}
