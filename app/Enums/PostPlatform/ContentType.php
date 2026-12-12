<?php

declare(strict_types=1);

namespace App\Enums\PostPlatform;

use App\Dto\MediaItem;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Media\CropPreset;
use App\Enums\Media\Type as MediaType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use App\Support\Social\MastodonPoll;
use App\Support\Social\Poll;
use App\Support\Social\ThreadsPoll;
use App\Support\Social\XPoll;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

enum ContentType: string
{
    // Instagram
    case InstagramFeed = 'instagram_feed';
    case InstagramReel = 'instagram_reel';
    case InstagramStory = 'instagram_story';
    case InstagramComment = 'instagram_comment';

    // LinkedIn — one type per account kind; the publish format (single image,
    // multi-image, video, or PDF document) is inferred from the attached media.
    case LinkedInPost = 'linkedin_post';

    // LinkedIn Page
    case LinkedInPagePost = 'linkedin_page_post';

    case LinkedInComment = 'linkedin_comment';

    // Facebook
    case FacebookPost = 'facebook_post';
    case FacebookReel = 'facebook_reel';
    case FacebookStory = 'facebook_story';

    // TikTok
    case TikTokVideo = 'tiktok_video';
    case TikTokPhoto = 'tiktok_photo';

    // YouTube
    case YouTubeShort = 'youtube_short';

    // X (Twitter)
    case XPost = 'x_post';
    case XPoll = 'x_poll';

    // Threads
    case ThreadsPost = 'threads_post';
    case ThreadsGhostPost = 'threads_ghost_post';
    case ThreadsPoll = 'threads_poll';

    // Pinterest
    case PinterestPin = 'pinterest_pin';
    case PinterestVideoPin = 'pinterest_video_pin';
    case PinterestCarousel = 'pinterest_carousel';

    // Bluesky
    case BlueskyPost = 'bluesky_post';

    // Mastodon
    case MastodonPost = 'mastodon_post';
    case MastodonPoll = 'mastodon_poll';

    // Telegram
    case TelegramPost = 'telegram_post';

    // Discord
    case DiscordMessage = 'discord_message';

    // Google Business Profile
    case GoogleBusinessPost = 'google_business_post';

    /**
     * AI generation format for an Instagram carousel. Not a content type —
     * carousel posts are persisted as InstagramFeed.
     */
    public const CAROUSEL_FORMAT = 'instagram_carousel';

    /**
     * Published without a caption, so the text is neither counted nor sent.
     * Mirrored by `CAPTIONLESS_CONTENT_TYPES` in `resources/js/types/app/content-type.ts`.
     */
    public function isCaptionless(): bool
    {
        return collect([self::FacebookStory, self::InstagramStory])->containsStrict($this);
    }

    /**
     * The rules of a network's poll (its question is the post text and it
     * takes no media), or null for any other type.
     *
     * @return class-string<Poll>|null
     */
    public function poll(): ?string
    {
        return match ($this) {
            self::XPoll => XPoll::class,
            self::MastodonPoll => MastodonPoll::class,
            self::ThreadsPoll => ThreadsPoll::class,
            self::InstagramFeed, self::InstagramReel, self::InstagramStory, self::InstagramComment,
            self::LinkedInPost, self::LinkedInPagePost, self::LinkedInComment,
            self::FacebookPost, self::FacebookReel, self::FacebookStory,
            self::TikTokVideo, self::TikTokPhoto, self::YouTubeShort, self::XPost,
            self::ThreadsPost, self::ThreadsGhostPost,
            self::PinterestPin, self::PinterestVideoPin, self::PinterestCarousel,
            self::BlueskyPost, self::MastodonPost, self::TelegramPost, self::DiscordMessage,
            self::GoogleBusinessPost => null,
        };
    }

    public function isPoll(): bool
    {
        return filled($this->poll());
    }

    public function isComment(): bool
    {
        return collect([self::InstagramComment, self::LinkedInComment])->containsStrict($this);
    }

    public function label(): string
    {
        return match ($this) {
            self::InstagramFeed => 'Feed Post',
            self::InstagramReel, self::FacebookReel => 'Reel',
            self::InstagramStory, self::FacebookStory => 'Story',
            self::LinkedInPost, self::LinkedInPagePost, self::FacebookPost, self::XPost,
            self::BlueskyPost, self::MastodonPost, self::TelegramPost, self::GoogleBusinessPost => 'Post',
            self::InstagramComment, self::LinkedInComment => 'Comment',
            self::TikTokVideo => 'Video',
            self::TikTokPhoto => 'Photo carousel',
            self::YouTubeShort => 'Short',
            self::XPoll, self::ThreadsPoll, self::MastodonPoll => 'Poll',
            self::ThreadsPost => 'Thread',
            self::ThreadsGhostPost => 'Ghost post',
            self::PinterestPin => 'Pin',
            self::PinterestVideoPin => 'Video Pin',
            self::PinterestCarousel => 'Carousel',
            self::DiscordMessage => 'Message',
        };
    }

    /**
     * The type's description; a poll's names how many choices it takes, and
     * every other description has no placeholder to fill.
     */
    public function description(): string
    {
        return (string) trans("posts.content_types.{$this->value}.description", ['min' => Poll::MIN_OPTIONS, 'max' => Poll::MAX_OPTIONS]);
    }

    public function platform(): SocialPlatform
    {
        return match ($this) {
            self::InstagramFeed, self::InstagramReel, self::InstagramStory, self::InstagramComment => SocialPlatform::Instagram,
            self::LinkedInPost, self::LinkedInComment => SocialPlatform::LinkedIn,
            self::LinkedInPagePost => SocialPlatform::LinkedInPage,
            self::FacebookPost, self::FacebookReel, self::FacebookStory => SocialPlatform::Facebook,
            self::TikTokVideo, self::TikTokPhoto => SocialPlatform::TikTok,
            self::YouTubeShort => SocialPlatform::YouTube,
            self::XPost, self::XPoll => SocialPlatform::X,
            self::ThreadsPost, self::ThreadsGhostPost, self::ThreadsPoll => SocialPlatform::Threads,
            self::PinterestPin, self::PinterestVideoPin, self::PinterestCarousel => SocialPlatform::Pinterest,
            self::BlueskyPost => SocialPlatform::Bluesky,
            self::MastodonPost, self::MastodonPoll => SocialPlatform::Mastodon,
            self::TelegramPost => SocialPlatform::Telegram,
            self::DiscordMessage => SocialPlatform::Discord,
            self::GoogleBusinessPost => SocialPlatform::GoogleBusiness,
        };
    }

    /**
     * Image dimensions for this format.
     *
     * @return array{width: int, height: int}
     */
    public function preferredImageDimensions(): array
    {
        return match ($this) {
            // Vertical 4:5 (Instagram preferred portrait, Threads mirrors it)
            self::InstagramFeed,
            self::ThreadsPost => ['width' => 1080, 'height' => 1350],

            // Square 1:1 (LinkedIn, X, Facebook, Bluesky, Mastodon)
            self::LinkedInPost,
            self::LinkedInPagePost,
            self::FacebookPost,
            self::XPost,
            self::BlueskyPost,
            self::MastodonPost => ['width' => 1080, 'height' => 1080],

            // Stories 9:16 (Instagram + Facebook)
            self::InstagramStory,
            self::FacebookStory => ['width' => 1080, 'height' => 1920],

            // Pinterest pin 2:3
            self::PinterestPin => ['width' => 1000, 'height' => 1500],

            // Default: 4:5 portrait (used for any other case)
            default => ['width' => 1080, 'height' => 1350],
        };
    }

    public function aspectRatio(): ?string
    {
        return match ($this) {
            self::InstagramFeed => '4:5',
            self::InstagramReel, self::InstagramStory => '9:16',
            self::FacebookReel, self::FacebookStory => '9:16',
            self::TikTokVideo, self::YouTubeShort => '9:16',
            self::TikTokPhoto => '1:1',
            self::PinterestPin, self::PinterestCarousel => '2:3',
            self::PinterestVideoPin => '9:16',
            default => null,
        };
    }

    /**
     * The character cap of a post: the account's own limit
     * (`SocialAccount::maxContentLength()`, an X account with long posts), else
     * the platform's, capped by the post type when the type belongs to that
     * platform (an X poll's question stays at the poll's cap even on an account
     * with long posts). The one formula save, publish, preview and the AI
     * assistant measure against.
     */
    public static function maxContentLengthFor(?SocialAccount $account, SocialPlatform $platform, ?self $type = null): int
    {
        $limit = $account?->maxContentLength() ?? $platform->maxContentLength();

        if ($type === self::XPoll && $type->isCompatibleWith($platform)) {
            return min($limit, XPoll::QUESTION_MAX_LENGTH);
        }

        return $limit;
    }

    public function maxMediaCount(): int
    {
        return match ($this) {
            self::InstagramFeed => 10,
            self::InstagramReel, self::InstagramStory => 1,
            self::LinkedInPost, self::LinkedInPagePost => 10,
            self::InstagramComment, self::LinkedInComment => 0,
            self::FacebookPost => 10,
            self::FacebookReel, self::FacebookStory => 1,
            self::TikTokVideo => 1,
            self::TikTokPhoto => 35,
            self::YouTubeShort => 1,
            self::XPost => 4,
            self::XPoll => 0,
            self::ThreadsPost => 10,
            self::ThreadsGhostPost, self::ThreadsPoll => 0,
            self::PinterestPin, self::PinterestVideoPin => 1,
            self::PinterestCarousel => 5,
            self::BlueskyPost => 4,
            self::MastodonPost => 4,
            self::MastodonPoll => 0,
            self::TelegramPost => 10,
            self::DiscordMessage => 10,
            self::GoogleBusinessPost => 1,
        };
    }

    /**
     * Maximum video duration in seconds for this content type, when the
     * platform publishes a hard cap via API. Null when unlimited or unknown.
     * TikTok's `creator_info` may lower the 10 min ceiling per account; the
     * editor reads it per account and TikTok rejects longer uploads itself.
     *
     * Single source of truth for web (via Inertia shared props), REST API,
     * and MCP content-type listings.
     */
    public function maxVideoDurationSec(): ?int
    {
        return match ($this) {
            self::InstagramFeed => 60,
            self::InstagramReel => 15 * 60,
            self::InstagramStory => 60,
            self::FacebookPost => 240 * 60,
            self::FacebookReel => 90,
            self::FacebookStory => 60,
            self::LinkedInPost, self::LinkedInPagePost => 10 * 60,
            self::YouTubeShort => 3 * 60,
            self::PinterestVideoPin => 15 * 60,
            self::XPost => 20 * 60,
            self::ThreadsPost => 5 * 60,
            self::BlueskyPost => 10 * 60,
            self::TikTokVideo => 10 * 60,
            default => null,
        };
    }

    /**
     * Minimum attachments required (0 = no floor beyond requiresMedia()).
     */
    public function minMediaCount(): int
    {
        return match ($this) {
            self::PinterestCarousel => 2,
            self::TikTokPhoto => 1,
            default => 0,
        };
    }

    /**
     * Whether animated GIFs are accepted (kept as GIF, not flattened to JPEG).
     */
    public function acceptsGif(): bool
    {
        return match ($this) {
            self::XPost, self::BlueskyPost, self::MastodonPost,
            self::DiscordMessage, self::TelegramPost,
            self::LinkedInPost, self::LinkedInPagePost => true,
            default => false,
        };
    }

    /**
     * Every type that takes video accepts QuickTime/MOV: every network we
     * publish to does. Bluesky's stored embed lexicon is `video/mp4`, but its
     * video service accepts MOV (`video/quicktime`) and transcodes it — same
     * list as the official app.
     */
    public function acceptsMov(): bool
    {
        return $this->supportsVideo();
    }

    /**
     * Per-type image size cap in bytes, capped at the global upload hard limit
     * (trypost.media.max_size_mb.image). Null when images are not accepted or
     * the platform has no tighter editor-side limit than that hard cap.
     * Telegram is the URL-publish limit (5 MB), not the multipart one.
     * Bluesky's blob limit is 2 MB, but BlueskyPublisher re-encodes every
     * non-GIF image under it, so capping the original here would only block
     * posts that publish fine.
     */
    public function maxImageBytes(): ?int
    {
        $bytes = match ($this) {
            self::InstagramFeed, self::InstagramStory => self::bytesFromMb(8),
            self::FacebookPost => self::bytesFromMb(4),
            self::FacebookStory => self::bytesFromMb(10),
            self::LinkedInPost, self::LinkedInPagePost => self::bytesFromMb(5),
            self::PinterestPin, self::PinterestCarousel => self::bytesFromMb(20),
            self::XPost => self::bytesFromMb(5),
            self::ThreadsPost => self::bytesFromMb(8),
            self::TikTokPhoto => self::bytesFromMb(20),
            self::MastodonPost => self::bytesFromMb(10),
            self::DiscordMessage => self::bytesFromMb(20),
            self::TelegramPost => self::bytesFromMb(5),
            default => null,
        };

        return self::capToHardLimit($bytes, MediaType::Image);
    }

    /**
     * Per-type video size cap in bytes, capped at the global upload hard limit
     * (trypost.media.max_size_mb.video). Null when videos are not accepted or
     * the platform has no tighter editor-side limit than that hard cap.
     * X is the `tweet_video` default entitlement (Premium allows more);
     * Telegram is the URL-publish limit (20 MB), not the multipart one.
     */
    public function maxVideoBytes(): ?int
    {
        $bytes = match ($this) {
            self::InstagramFeed, self::InstagramStory => self::bytesFromMb(100),
            self::InstagramReel => self::bytesFromMb(300),
            self::FacebookPost => self::bytesFromGb(10),
            self::FacebookReel, self::FacebookStory => self::bytesFromGb(1),
            self::LinkedInPost, self::LinkedInPagePost => self::bytesFromGb(5),
            self::YouTubeShort => self::bytesFromGb(256),
            self::PinterestVideoPin => self::bytesFromGb(2),
            self::XPost => self::bytesFromGb(8),
            self::ThreadsPost => self::bytesFromGb(1),
            self::BlueskyPost => self::bytesFromDecimalMb(300),
            self::TikTokVideo => self::bytesFromGb(4),
            self::MastodonPost => self::bytesFromMb(40),
            self::DiscordMessage => self::bytesFromMb(20),
            self::TelegramPost => self::bytesFromMb(20),
            default => null,
        };

        return self::capToHardLimit($bytes, MediaType::Video);
    }

    /**
     * Per-type PDF size cap in bytes, capped at the global upload hard limit.
     * Null when documents are not accepted.
     */
    public function maxDocumentBytes(): ?int
    {
        $bytes = match ($this) {
            self::LinkedInPost, self::LinkedInPagePost => self::bytesFromMb(100),
            default => null,
        };

        return self::capToHardLimit($bytes, MediaType::Document);
    }

    /**
     * Aspect-ratio window (width / height) enforced by the editor and by
     * ContentTypeCompatibleWithMedia at save and publish, per kind of media. Only
     * the ratios each network documents as accepted are enforced; a ratio it only
     * recommends (9:16 for Reels, Stories and Shorts) is not. GIFs and still
     * images the publisher fits into the story frame (autoFitsImage) are never
     * checked. Sources (checked 2026-10-06):
     *
     * - Instagram (https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-user/media):
     *   images 4:5 to 1.91:1 (3:4 accepted live, see .ai/rules/post-platform.md);
     *   Reels 0.01:1 to 10:1, and a single feed video is published as a Reel;
     *   story videos 0.1:1 to 10:1.
     * - Facebook Reels (https://developers.facebook.com/docs/video-api/guides/reels-publishing) and
     *   Page Stories (https://developers.facebook.com/docs/page-stories-api): video 9 x 16.
     * - YouTube publishes a wider video as a regular video, not a Short
     *   (https://support.google.com/youtube/answer/15424877), so no limit.
     * - Threads images 10:1 (https://developers.facebook.com/docs/threads/overview) and Telegram
     *   sendPhoto at most 20 (https://core.telegram.org/bots/api#sendphoto).
     *
     * @return array{min: float, max: float}|null
     */
    public function aspectRatioBounds(MediaType $type, bool $isGif = false): ?array
    {
        if ($isGif) {
            return null;
        }

        return match ($type) {
            MediaType::Image => $this->imageAspectRatioBounds(),
            MediaType::Video => $this->videoAspectRatioBounds(),
            default => null,
        };
    }

    /**
     * @return array{min: float, max: float}|null
     */
    private function imageAspectRatioBounds(): ?array
    {
        return match ($this) {
            self::InstagramFeed => ['min' => 0.75, 'max' => 1.91],
            self::ThreadsPost => ['min' => 0.1, 'max' => 10.0],
            self::TelegramPost => ['min' => 0.05, 'max' => 20.0],
            default => null,
        };
    }

    /**
     * @return array{min: float, max: float}|null
     */
    private function videoAspectRatioBounds(): ?array
    {
        return match ($this) {
            self::InstagramFeed, self::InstagramReel => ['min' => 0.01, 'max' => 10.0],
            self::InstagramStory => ['min' => 0.1, 'max' => 10.0],
            self::FacebookReel, self::FacebookStory => ['min' => 0.5, 'max' => 0.6],
            default => null,
        };
    }

    /**
     * Hard pixel limits for still images, only where the network's official
     * docs state them (checked 2026-09-30). A null side is not limited.
     *
     * - Google Business Profile: "all photos must measure a minimum of 250px on
     *   the short edge" (https://developers.google.com/my-business/reference/rest/v4/accounts.locations.media).
     *   A 10,000 px maximum is sometimes cited, but it is not in Google's API docs, so it is not enforced.
     * - X: the API docs (https://docs.x.com/x-api/media/quickstart/best-practices) state no pixel
     *   limit for still images; the 8192x8192 cap only appears in API error reports, so none.
     * - Threads (https://developers.facebook.com/docs/threads/overview) scales widths outside
     *   320-1440 itself, so none; its 10:1 ratio limit lives in aspectRatioBounds().
     * - Telegram sendPhoto (https://core.telegram.org/bots/api#sendphoto): width + height must not
     *   exceed 10000 in total (a sum, not a per-side bound, so not expressed here) and the ratio
     *   must be at most 20 (aspectRatioBounds()).
     * - LinkedIn (https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/images-api)
     *   caps the pixel count (36,152,320), not a side; TikTok photos (https://developers.tiktok.com/doc/content-posting-api-media-transfer-guide)
     *   say "maximum 1080p" without a rejection rule. Neither is enforced.
     *
     * @return array{min_width: int|null, min_height: int|null, max_width: int|null, max_height: int|null}|null
     */
    public function imageDimensionBounds(): ?array
    {
        return match ($this) {
            self::GoogleBusinessPost => ['min_width' => 250, 'min_height' => 250, 'max_width' => null, 'max_height' => null],
            default => null,
        };
    }

    /**
     * Network and post type, as named in per-destination media messages
     * ("Instagram · Feed Post").
     */
    public function destinationLabel(): string
    {
        return $this->platform()->label().' · '.trans("posts.content_types.{$this->value}.label");
    }

    /**
     * Fixed crop presets the media editor offers after Freeform and Original,
     * in display order for this content type. Every ratio must
     * sit inside the image aspectRatioBounds() (CropPresetBoundsTest).
     *
     * @return list<CropPreset>
     */
    public function cropPresets(): array
    {
        return match ($this) {
            self::InstagramFeed => [CropPreset::Portrait3x4, CropPreset::Portrait4x5, CropPreset::Square, CropPreset::Landscape191x100],
            self::InstagramStory, self::InstagramReel, self::FacebookStory, self::FacebookReel,
            self::TikTokVideo, self::YouTubeShort => [CropPreset::Portrait9x16],
            self::XPost, self::XPoll => [CropPreset::Square, CropPreset::Landscape4x3, CropPreset::Landscape16x9, CropPreset::Landscape2x1],
            self::TikTokPhoto => [CropPreset::Landscape4x3, CropPreset::Landscape16x9, CropPreset::Portrait9x16, CropPreset::Square],
            self::FacebookPost, self::LinkedInPost, self::LinkedInPagePost => [CropPreset::Square, CropPreset::Landscape191x100],
            self::PinterestPin, self::PinterestCarousel => [CropPreset::Portrait2x3, CropPreset::Square],
            self::PinterestVideoPin => [CropPreset::Portrait2x3],
            self::ThreadsPost, self::ThreadsGhostPost, self::ThreadsPoll => [CropPreset::Square, CropPreset::Portrait4x5, CropPreset::Landscape191x100],
            self::BlueskyPost, self::MastodonPost, self::MastodonPoll => [CropPreset::Square, CropPreset::Landscape16x9],
            self::GoogleBusinessPost => [CropPreset::Landscape4x3, CropPreset::Square],
            self::TelegramPost, self::DiscordMessage, self::InstagramComment, self::LinkedInComment => self::defaultCropPresets(),
        };
    }

    /**
     * Crop presets when no channel is selected.
     *
     * @return list<CropPreset>
     */
    public static function defaultCropPresets(): array
    {
        return [CropPreset::Square, CropPreset::Portrait9x16];
    }

    /**
     * Whether the editor offers the Alt Text tab for images of this type.
     */
    public function supportsImageAltText(): bool
    {
        return $this->supportsImage() && $this->platform()->supportsImageAltText();
    }

    /**
     * Whether the editor offers the Alt Text tab for videos of this type.
     */
    public function supportsVideoAltText(): bool
    {
        return $this->supportsVideo() && $this->platform()->supportsVideoAltText();
    }

    /**
     * Whether the editor offers Tag People (Instagram posts only, not stories or reels).
     */
    public function supportsUserTags(): bool
    {
        return $this === self::InstagramFeed;
    }

    /**
     * Whether a video of this type gets a Thumbnail (cover frame) tab.
     */
    public function supportsVideoCover(): bool
    {
        return collect([self::InstagramFeed, self::InstagramReel, self::TikTokVideo, self::PinterestVideoPin])
            ->containsStrict($this);
    }

    /**
     * Whether a video of this type may take an image as its cover
     * (`media.*.meta.cover`): Instagram takes `cover_url` on Reels only,
     * YouTube sets a Short's thumbnail once the video is processed, Facebook
     * takes a feed video's `thumb` on upload and a Reel's cover once it is up,
     * while the Reel cover's permission is on (`GatedFeature::FacebookReelCover`).
     * A type here that takes no frame time gets the picked frame as an image.
     */
    public function supportsCustomVideoCover(): bool
    {
        if ($this === self::FacebookReel) {
            return ChannelPermissions::enabled($this->platform(), GatedFeature::FacebookReelCover);
        }

        return collect([self::InstagramReel, self::YouTubeShort, self::FacebookPost])->containsStrict($this);
    }

    /**
     * How the media editor frames an uploaded cover image: Reels and Shorts
     * show it at 9:16, while a Facebook feed video takes it at its own ratio
     * (Meta recommends the video's), so the editor keeps the image's.
     */
    public function coverCropPreset(): CropPreset
    {
        if ($this === self::FacebookPost) {
            return CropPreset::Original;
        }

        return CropPreset::Portrait9x16;
    }

    /**
     * Whether the editor should auto-fit still images into the story frame.
     */
    public function autoFitsImage(): bool
    {
        return collect([self::InstagramStory, self::FacebookStory])->containsStrict($this);
    }

    /**
     * Full media-rule payload for the Vue editor (and any other consumer).
     * Shared once via Inertia — do not re-hardcode these numbers in JS.
     *
     * @return array{
     *     max_files: int,
     *     min_files: int|null,
     *     accept_images: bool,
     *     accept_videos: bool,
     *     accept_documents: bool,
     *     requires_media: bool,
     *     accepts_gif: bool,
     *     accepts_mov: bool,
     *     forbids_mixed_media: bool,
     *     max_image_bytes: int|null,
     *     max_video_bytes: int|null,
     *     max_document_bytes: int|null,
     *     max_video_duration_sec: int|null,
     *     aspect_ratio_min: float|null,
     *     aspect_ratio_max: float|null,
     *     video_aspect_ratio_min: float|null,
     *     video_aspect_ratio_max: float|null,
     *     auto_fits_image: bool,
     *     crop_presets: list<string>,
     *     supports_alt_text: bool,
     *     supports_video_alt_text: bool,
     *     supports_user_tags: bool,
     *     supports_video_cover: bool,
     *     supports_custom_video_cover: bool,
     *     cover_crop_preset: string,
     *     platform_label: string,
     *     image_min_width: int|null,
     *     image_min_height: int|null,
     *     image_max_width: int|null,
     *     image_max_height: int|null
     * }
     */
    public function mediaRules(): array
    {
        $imageBounds = $this->aspectRatioBounds(MediaType::Image);
        $videoBounds = $this->aspectRatioBounds(MediaType::Video);
        $dimensions = $this->imageDimensionBounds();
        $minFiles = $this->minMediaCount();

        return [
            'max_files' => $this->maxMediaCount(),
            'min_files' => $minFiles > 0 ? $minFiles : null,
            'accept_images' => $this->supportsImage(),
            'accept_videos' => $this->supportsVideo(),
            'accept_documents' => $this->supportsDocument(),
            'requires_media' => $this->requiresMedia(),
            'accepts_gif' => $this->acceptsGif(),
            'accepts_mov' => $this->acceptsMov(),
            'forbids_mixed_media' => ! $this->supportsMixedMedia(),
            'max_image_bytes' => $this->maxImageBytes(),
            'max_video_bytes' => $this->maxVideoBytes(),
            'max_document_bytes' => $this->maxDocumentBytes(),
            'max_video_duration_sec' => $this->maxVideoDurationSec(),
            'aspect_ratio_min' => $imageBounds['min'] ?? null,
            'aspect_ratio_max' => $imageBounds['max'] ?? null,
            'video_aspect_ratio_min' => $videoBounds['min'] ?? null,
            'video_aspect_ratio_max' => $videoBounds['max'] ?? null,
            'auto_fits_image' => $this->autoFitsImage(),
            'crop_presets' => CropPreset::valuesOf($this->cropPresets()),
            'supports_alt_text' => $this->supportsImageAltText(),
            'supports_video_alt_text' => $this->supportsVideoAltText(),
            'supports_user_tags' => $this->supportsUserTags(),
            'supports_video_cover' => $this->supportsVideoCover(),
            'supports_custom_video_cover' => $this->supportsCustomVideoCover(),
            'cover_crop_preset' => $this->coverCropPreset()->value,
            'platform_label' => $this->platform()->label(),
            'image_min_width' => $dimensions['min_width'] ?? null,
            'image_min_height' => $dimensions['min_height'] ?? null,
            'image_max_width' => $dimensions['max_width'] ?? null,
            'image_max_height' => $dimensions['max_height'] ?? null,
        ];
    }

    /**
     * Content-type row for REST and MCP, using the editor's media rules.
     *
     * @return array{
     *     value: string,
     *     label: string,
     *     description: string,
     *     max_media_count: int,
     *     min_media_count: int,
     *     requires_media: bool,
     *     accept_images: bool,
     *     accept_videos: bool,
     *     accept_documents: bool,
     *     accepts_gif: bool,
     *     accepts_mov: bool,
     *     forbids_mixed_media: bool,
     *     max_video_duration_sec: int|null,
     *     max_image_bytes: int|null,
     *     max_video_bytes: int|null,
     *     max_document_bytes: int|null,
     *     aspect_ratio_min: float|null,
     *     aspect_ratio_max: float|null,
     *     video_aspect_ratio_min: float|null,
     *     video_aspect_ratio_max: float|null,
     *     auto_fits_image: bool,
     *     image_min_width: int|null,
     *     image_min_height: int|null,
     *     image_max_width: int|null,
     *     image_max_height: int|null,
     *     supports_alt_text: bool,
     *     supports_video_alt_text: bool,
     *     supports_user_tags: bool,
     *     supports_video_cover: bool,
     *     supports_custom_video_cover: bool,
     *     captionless: bool,
     *     document_must_be_alone: bool,
     *     supports_thread_replies: bool,
     *     max_thread_replies: int|null
     * }
     */
    public function toListingArray(SocialPlatform $platform): array
    {
        $mediaRules = $this->mediaRules();
        $takesThreadReplies = $this->takesThreadReplies($platform);

        return [
            'value' => $this->value,
            'label' => $this->label(),
            'description' => $this->description(),
            'max_media_count' => $mediaRules['max_files'],
            'min_media_count' => $mediaRules['min_files'] ?? 0,
            'requires_media' => $mediaRules['requires_media'],
            ...Arr::only($mediaRules, [
                'accept_images',
                'accept_videos',
                'accept_documents',
                'accepts_gif',
                'accepts_mov',
                'forbids_mixed_media',
            ]),
            'max_video_duration_sec' => $mediaRules['max_video_duration_sec'],
            ...Arr::only($mediaRules, [
                'max_image_bytes',
                'max_video_bytes',
                'max_document_bytes',
                'aspect_ratio_min',
                'aspect_ratio_max',
                'video_aspect_ratio_min',
                'video_aspect_ratio_max',
                'auto_fits_image',
                'image_min_width',
                'image_min_height',
                'image_max_width',
                'image_max_height',
                'supports_alt_text',
                'supports_video_alt_text',
                'supports_user_tags',
                'supports_video_cover',
                'supports_custom_video_cover',
            ]),
            'captionless' => $this->isCaptionless(),
            'document_must_be_alone' => $mediaRules['accept_documents'],
            'supports_thread_replies' => $takesThreadReplies,
            'max_thread_replies' => $takesThreadReplies ? ThreadReplies::maxReplies($platform) : null,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function mediaRulesForFrontend(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type): array => [$type->value => $type->mediaRules()])
            ->all();
    }

    private static function bytesFromMb(int $megabytes): int
    {
        return $megabytes * 1024 * 1024;
    }

    private static function bytesFromGb(int $gigabytes): int
    {
        return $gigabytes * 1024 * 1024 * 1024;
    }

    /**
     * For caps declared in plain decimal bytes (Bluesky's lexicon), not MiB.
     */
    private static function bytesFromDecimalMb(int $megabytes): int
    {
        return $megabytes * 1_000_000;
    }

    /**
     * Never advertise a soft platform ceiling above what trypost.media allows
     * on upload (web / API / MCP signed URL).
     */
    private static function capToHardLimit(?int $platformBytes, MediaType $type): ?int
    {
        return transform($platformBytes, fn (int $bytes): int => min($bytes, $type->maxSizeInBytes()));
    }

    public function supportsVideo(): bool
    {
        return match ($this) {
            self::InstagramFeed, self::InstagramReel, self::InstagramStory => true,
            self::LinkedInPost, self::LinkedInPagePost => true,
            self::InstagramComment, self::LinkedInComment => false,
            self::FacebookPost, self::FacebookReel, self::FacebookStory => true,
            self::TikTokVideo => true,
            self::TikTokPhoto => false,
            self::YouTubeShort => true,
            self::XPost => true,
            self::XPoll => false,
            self::ThreadsPost => true,
            self::ThreadsGhostPost, self::ThreadsPoll => false,
            self::PinterestVideoPin => true,
            self::PinterestPin, self::PinterestCarousel => false,
            self::BlueskyPost => true,
            self::MastodonPost => true,
            self::MastodonPoll => false,
            self::TelegramPost => true,
            self::DiscordMessage => true,
            self::GoogleBusinessPost => false,
        };
    }

    public function supportsImage(): bool
    {
        return match ($this) {
            self::InstagramReel => false,
            self::FacebookReel => false,
            self::TikTokVideo => false,
            self::TikTokPhoto => true,
            self::YouTubeShort => false,
            self::ThreadsGhostPost => false,
            self::XPoll, self::MastodonPoll, self::ThreadsPoll => false,
            self::PinterestVideoPin => false,
            self::InstagramComment, self::LinkedInComment => false,
            default => true,
        };
    }

    /**
     * Whether this content type can carry a PDF document (the swipeable LinkedIn
     * document/carousel). LinkedIn infers the document format from a PDF being
     * attached; the document is always the only attachment (see the media rule).
     */
    public function supportsDocument(): bool
    {
        return match ($this) {
            self::LinkedInPost, self::LinkedInPagePost => true,
            default => false,
        };
    }

    /**
     * Whether a single post may carry images and a video together. Most
     * targets accept only one or the other; this is conservative and lists
     * only the types we've confirmed reject mixed media (e.g. a Bluesky post
     * embed is `images` XOR `video`, never both).
     */
    public function supportsMixedMedia(): bool
    {
        return match ($this) {
            self::BlueskyPost => false,
            // LinkedIn publishes images XOR one video XOR one document — never mixed.
            self::LinkedInPost, self::LinkedInPagePost => false,
            // TikTok publishes photos (up to 35) XOR one video.
            self::TikTokVideo, self::TikTokPhoto => false,
            default => true,
        };
    }

    /**
     * Whether this content type carries a text caption visible to viewers.
     * Stories are image-overlay only — viewers don't see a separate caption.
     */
    public function supportsCaption(): bool
    {
        return ! $this->isCaptionless();
    }

    public function requiresMedia(): bool
    {
        return match ($this) {
            self::LinkedInPost, self::LinkedInPagePost, self::InstagramComment, self::LinkedInComment => false,
            self::XPost, self::XPoll => false,
            self::ThreadsPost, self::ThreadsGhostPost, self::ThreadsPoll => false,
            self::BlueskyPost => false,
            self::MastodonPost, self::MastodonPoll => false,
            self::TelegramPost => false,
            self::FacebookPost => false,
            self::DiscordMessage => false,
            self::GoogleBusinessPost => false,
            default => true,
        };
    }

    /**
     * Platforms this content_type can be assigned to. Most content types are
     * tied to a single platform. Instagram feed, reel and story work for
     * both login variants. Comment types are used only for replies.
     *
     * @return array<SocialPlatform>
     */
    public function compatiblePlatforms(): array
    {
        if ($this->isComment()) {
            return [];
        }

        $platform = $this->platform();

        if ($platform === SocialPlatform::Instagram) {
            return [SocialPlatform::Instagram, SocialPlatform::InstagramFacebook, SocialPlatform::InstagramUnified];
        }

        return [$platform];
    }

    /**
     * How many characters `$text`, plus what the network adds to it
     * (`$reserved`), goes over `maxContentLengthFor()`; 0 when it fits.
     */
    public static function overflowFor(?SocialAccount $account, SocialPlatform $platform, ?self $type, string $text, int $reserved = 0): int
    {
        return max(0, Str::length($text) + $reserved - self::maxContentLengthFor($account, $platform, $type));
    }

    /**
     * Whether a post of this type can go to `$platform` (`compatiblePlatforms()`).
     */
    public function isCompatibleWith(SocialPlatform $platform): bool
    {
        return collect($this->compatiblePlatforms())->containsStrict($platform);
    }

    /**
     * Get all content types for a specific platform. Treats InstagramFacebook
     * as an alias for Instagram so both flavors get the same content types.
     *
     * @return array<self>
     */
    public static function forPlatform(SocialPlatform $platform): array
    {
        return Arr::where(self::cases(), fn (self $type): bool => $type->isCompatibleWith($platform));
    }

    /**
     * Get the default content type for a platform.
     */
    public static function defaultFor(SocialPlatform $platform): self
    {
        return match ($platform) {
            SocialPlatform::Instagram, SocialPlatform::InstagramFacebook, SocialPlatform::InstagramUnified => self::InstagramFeed,
            SocialPlatform::LinkedIn => self::LinkedInPost,
            SocialPlatform::LinkedInPage => self::LinkedInPagePost,
            SocialPlatform::Facebook => self::FacebookPost,
            SocialPlatform::TikTok => self::TikTokVideo,
            SocialPlatform::YouTube => self::YouTubeShort,
            SocialPlatform::X => self::XPost,
            SocialPlatform::Threads => self::ThreadsPost,
            SocialPlatform::Pinterest => self::PinterestPin,
            SocialPlatform::Bluesky => self::BlueskyPost,
            SocialPlatform::Mastodon => self::MastodonPost,
            SocialPlatform::Telegram => self::TelegramPost,
            SocialPlatform::Discord => self::DiscordMessage,
            SocialPlatform::GoogleBusiness => self::GoogleBusinessPost,
        };
    }

    /**
     * Networks with no post-type choice: the attached media decides the type,
     * as `derivedContentType.ts` does in the composer.
     */
    public static function derivesFromMedia(SocialPlatform $platform): bool
    {
        return collect([SocialPlatform::Pinterest, SocialPlatform::TikTok])->containsStrict($platform);
    }

    /**
     * The post's type on the network, or the one its media implies when it has none.
     */
    public static function forPost(Post $post, SocialPlatform $platform): self
    {
        return $post->content_type ?? self::forMedia($platform, $post->media ?? []);
    }

    /**
     * The type the composer sends for a destination that names none: on Pinterest
     * and TikTok the media decides it (a video makes a video pin or video, several
     * images a carousel, images alone TikTok photos), every other network takes
     * its default type.
     *
     * @param  array<int, mixed>  $media
     */
    public static function forMedia(SocialPlatform $platform, array $media): self
    {
        if (! self::derivesFromMedia($platform)) {
            return self::defaultFor($platform);
        }

        $items = collect($media)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(MediaItem::fromArray(...));
        $hasVideo = $items->contains->isVideo();

        return match ($platform) {
            SocialPlatform::Pinterest => match (true) {
                $hasVideo => self::PinterestVideoPin,
                $items->count() > 1 => self::PinterestCarousel,
                default => self::PinterestPin,
            },
            SocialPlatform::TikTok => match (true) {
                $items->isEmpty(), $hasVideo => self::TikTokVideo,
                default => self::TikTokPhoto,
            },
            default => self::defaultFor($platform),
        };
    }

    /**
     * A content type given as the enum or its value; anything else is null.
     */
    public static function resolve(mixed $contentType): ?self
    {
        return match (true) {
            $contentType instanceof self => $contentType,
            is_string($contentType) => self::tryFrom($contentType),
            default => null,
        };
    }

    /**
     * The content type an imported publication is shown as. One place for every
     * platform and publication type pair.
     */
    public static function fromPublication(SocialPlatform $platform, PublicationContentType $type): self
    {
        return match ($platform) {
            SocialPlatform::Instagram, SocialPlatform::InstagramFacebook, SocialPlatform::InstagramUnified => match ($type) {
                PublicationContentType::Reel => self::InstagramReel,
                PublicationContentType::Story => self::InstagramStory,
                default => self::InstagramFeed,
            },
            SocialPlatform::Facebook => match ($type) {
                PublicationContentType::Reel => self::FacebookReel,
                PublicationContentType::Story => self::FacebookStory,
                default => self::FacebookPost,
            },
            SocialPlatform::TikTok => match ($type) {
                PublicationContentType::Image, PublicationContentType::Carousel => self::TikTokPhoto,
                default => self::TikTokVideo,
            },
            SocialPlatform::Pinterest => match ($type) {
                PublicationContentType::Video => self::PinterestVideoPin,
                PublicationContentType::Carousel => self::PinterestCarousel,
                default => self::PinterestPin,
            },
            SocialPlatform::X => match ($type) {
                PublicationContentType::Poll => self::XPoll,
                default => self::XPost,
            },
            SocialPlatform::Mastodon => match ($type) {
                PublicationContentType::Poll => self::MastodonPoll,
                default => self::MastodonPost,
            },
            SocialPlatform::Threads => match ($type) {
                PublicationContentType::Poll => self::ThreadsPoll,
                default => self::ThreadsPost,
            },
            default => self::defaultFor($platform),
        };
    }

    /**
     * Whether a post of this type takes thread replies: its network chains
     * them and the type does not stand alone (`replies.standalone_types`).
     */
    public function takesThreadReplies(SocialPlatform $platform): bool
    {
        return $this->isCompatibleWith($platform) && ThreadReplies::supportsPostType($platform, $this);
    }
}
