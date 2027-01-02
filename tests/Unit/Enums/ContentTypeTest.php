<?php

declare(strict_types=1);

use App\Enums\Media\CropPreset;
use App\Enums\Media\Type as MediaType;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Support\Social\MastodonPoll;
use App\Support\Social\ThreadsPoll;
use App\Support\Social\XPoll;

test('content type has correct labels', function (): void {
    expect(ContentType::InstagramFeed->label())->toBe('Feed Post');
    expect(ContentType::InstagramReel->label())->toBe('Reel');
    expect(ContentType::InstagramStory->label())->toBe('Story');
    expect(ContentType::LinkedInPost->label())->toBe('Post');
    expect(ContentType::YouTubeShort->label())->toBe('Short');
    expect(ContentType::XPost->label())->toBe('Post');
    expect(ContentType::XPoll->label())->toBe('Poll');
    expect(ContentType::TikTokVideo->label())->toBe('Video');
    expect(ContentType::PinterestPin->label())->toBe('Pin');
    expect(ContentType::PinterestVideoPin->label())->toBe('Video Pin');
    expect(ContentType::BlueskyPost->label())->toBe('Post');
    expect(ContentType::MastodonPost->label())->toBe('Post');
});

test('content type has correct descriptions', function (): void {
    expect(ContentType::InstagramFeed->description())->toContain('feed');
    expect(ContentType::InstagramReel->description())->toContain('15 minutes');
    expect(ContentType::FacebookReel->description())->toContain('90 seconds');
    expect(ContentType::InstagramStory->description())->toContain('24 hours');
    expect(ContentType::YouTubeShort->description())->toContain('3 minutes');
});

test('content type exposes max video duration in seconds', function (): void {
    expect(ContentType::InstagramReel->maxVideoDurationSec())->toBe(15 * 60);
    expect(ContentType::FacebookReel->maxVideoDurationSec())->toBe(90);
    expect(ContentType::YouTubeShort->maxVideoDurationSec())->toBe(3 * 60);
    expect(ContentType::XPost->maxVideoDurationSec())->toBe(20 * 60);
    expect(ContentType::BlueskyPost->maxVideoDurationSec())->toBe(10 * 60);
    expect(ContentType::TikTokVideo->maxVideoDurationSec())->toBe(10 * 60);
});

test('media rules for frontend expose the full editor rule set keyed by content type', function (): void {
    $rules = ContentType::mediaRulesForFrontend();

    expect($rules)->toHaveCount(count(ContentType::cases()));

    expect($rules['instagram_reel'])->toMatchArray([
        'max_files' => 1,
        'accept_images' => false,
        'accept_videos' => true,
        'requires_media' => true,
        'max_video_bytes' => 300 * 1024 * 1024,
        'max_video_duration_sec' => 900,
        'aspect_ratio_min' => null,
        'aspect_ratio_max' => null,
        'video_aspect_ratio_min' => 0.01,
        'video_aspect_ratio_max' => 10.0,
    ]);

    expect($rules['facebook_reel']['max_video_duration_sec'])->toBe(90);
    expect($rules['tiktok_video']['max_video_duration_sec'])->toBe(10 * 60);
    expect($rules['linkedin_post']['max_document_bytes'])->toBe(100 * 1024 * 1024);
    expect($rules['pinterest_carousel']['min_files'])->toBe(2);
    expect($rules['x_post']['accepts_gif'])->toBeTrue();
    expect($rules['instagram_feed']['requires_media'])->toBeTrue();
    expect($rules['instagram_feed'])->toMatchArray(['aspect_ratio_min' => 0.75, 'aspect_ratio_max' => 1.91, 'video_aspect_ratio_min' => 0.01, 'video_aspect_ratio_max' => 10.0]);
    expect($rules['instagram_story'])->toMatchArray(['aspect_ratio_min' => null, 'video_aspect_ratio_min' => 0.1, 'video_aspect_ratio_max' => 10.0]);
    expect($rules['facebook_reel'])->toMatchArray(['video_aspect_ratio_min' => 0.5, 'video_aspect_ratio_max' => 0.6]);
    expect($rules['youtube_short'])->toMatchArray(['video_aspect_ratio_min' => 0.01, 'video_aspect_ratio_max' => 1.0]);
    expect($rules['discord_message']['accepts_gif'])->toBeTrue();
    expect($rules['telegram_post']['accepts_gif'])->toBeTrue();
    expect($rules['bluesky_post']['accepts_mov'])->toBeTrue();
    expect($rules['x_post']['accepts_mov'])->toBeTrue();
});

test('listing array mirrors media capability fields for api and mcp', function (): void {
    $listing = ContentType::PinterestCarousel->toListingArray(Platform::Pinterest);

    expect($listing)->toMatchArray([
        'value' => 'pinterest_carousel',
        'max_media_count' => 5,
        'min_media_count' => 2,
        'requires_media' => true,
        'accept_images' => true,
        'accept_videos' => false,
    ]);

    expect(ContentType::InstagramReel->toListingArray(Platform::Instagram)['accept_images'])->toBeFalse();
});

test('media rules reuse enum capability helpers', function (): void {
    $rules = ContentType::InstagramStory->mediaRules();

    expect($rules['accept_images'])->toBe(ContentType::InstagramStory->supportsImage())
        ->and($rules['accept_videos'])->toBe(ContentType::InstagramStory->supportsVideo())
        ->and($rules['auto_fits_image'])->toBeTrue()
        ->and($rules['max_files'])->toBe(ContentType::InstagramStory->maxMediaCount());
});

test('content type maps to correct platform', function (): void {
    expect(ContentType::InstagramFeed->platform())->toBe(Platform::Instagram);
    expect(ContentType::InstagramReel->platform())->toBe(Platform::Instagram);
    expect(ContentType::LinkedInPost->platform())->toBe(Platform::LinkedIn);
    expect(ContentType::LinkedInPagePost->platform())->toBe(Platform::LinkedInPage);
    expect(ContentType::FacebookPost->platform())->toBe(Platform::Facebook);
    expect(ContentType::TikTokVideo->platform())->toBe(Platform::TikTok);
    expect(ContentType::YouTubeShort->platform())->toBe(Platform::YouTube);
    expect(ContentType::XPost->platform())->toBe(Platform::X);
    expect(ContentType::XPoll->platform())->toBe(Platform::X);
    expect(ContentType::ThreadsPost->platform())->toBe(Platform::Threads);
    expect(ContentType::PinterestPin->platform())->toBe(Platform::Pinterest);
    expect(ContentType::BlueskyPost->platform())->toBe(Platform::Bluesky);
    expect(ContentType::MastodonPost->platform())->toBe(Platform::Mastodon);
});

test('content type has correct aspect ratios', function (): void {
    expect(ContentType::InstagramFeed->aspectRatio())->toBe('4:5');
    expect(ContentType::InstagramReel->aspectRatio())->toBe('9:16');
    expect(ContentType::InstagramStory->aspectRatio())->toBe('9:16');
    expect(ContentType::YouTubeShort->aspectRatio())->toBe('9:16');
    expect(ContentType::TikTokVideo->aspectRatio())->toBe('9:16');
    expect(ContentType::PinterestPin->aspectRatio())->toBe('2:3');
    expect(ContentType::LinkedInPost->aspectRatio())->toBeNull();
    expect(ContentType::XPost->aspectRatio())->toBeNull();
});

test('instagram_carousel is not a content type — it is an AI generation format only', function (): void {
    expect(ContentType::tryFrom('instagram_carousel'))->toBeNull();
});

test('content type has correct max media count', function (): void {
    expect(ContentType::InstagramFeed->maxMediaCount())->toBe(20);
    expect(ContentType::InstagramReel->maxMediaCount())->toBe(1);
    expect(ContentType::LinkedInPost->maxMediaCount())->toBe(10);
    expect(ContentType::XPost->maxMediaCount())->toBe(4);
    expect(ContentType::XPoll->maxMediaCount())->toBe(0);
    expect(ContentType::PinterestCarousel->maxMediaCount())->toBe(5);
    expect(ContentType::BlueskyPost->maxMediaCount())->toBe(4);
});

test('content type supports video correctly', function (): void {
    expect(ContentType::InstagramFeed->supportsVideo())->toBeTrue();
    expect(ContentType::InstagramReel->supportsVideo())->toBeTrue();
    expect(ContentType::TikTokVideo->supportsVideo())->toBeTrue();
    expect(ContentType::YouTubeShort->supportsVideo())->toBeTrue();
    expect(ContentType::LinkedInPost->supportsVideo())->toBeTrue();
    expect(ContentType::PinterestPin->supportsVideo())->toBeFalse();
    expect(ContentType::XPoll->supportsVideo())->toBeFalse();
});

test('content type supports image correctly', function (): void {
    expect(ContentType::InstagramFeed->supportsImage())->toBeTrue();
    expect(ContentType::InstagramStory->supportsImage())->toBeTrue();
    expect(ContentType::LinkedInPost->supportsImage())->toBeTrue();
    expect(ContentType::InstagramReel->supportsImage())->toBeFalse();
    expect(ContentType::FacebookReel->supportsImage())->toBeFalse();
    expect(ContentType::FacebookStory->supportsImage())->toBeTrue();
    expect(ContentType::FacebookStory->autoFitsImage())->toBeTrue();
    expect(ContentType::TikTokVideo->supportsImage())->toBeFalse();
    expect(ContentType::YouTubeShort->supportsImage())->toBeFalse();
    expect(ContentType::XPoll->supportsImage())->toBeFalse();
});

test('content type supports mixed media correctly', function (): void {
    // A Bluesky embed is images XOR video, so it can't carry both.
    expect(ContentType::BlueskyPost->supportsMixedMedia())->toBeFalse();
    // Multi-attachment messengers can mix an image and a video.
    expect(ContentType::DiscordMessage->supportsMixedMedia())->toBeTrue();
    expect(ContentType::TelegramPost->supportsMixedMedia())->toBeTrue();
});

test('content type requires media correctly', function (): void {
    expect(ContentType::InstagramReel->requiresMedia())->toBeTrue();
    expect(ContentType::InstagramFeed->requiresMedia())->toBeTrue();
    expect(ContentType::TikTokVideo->requiresMedia())->toBeTrue();
    expect(ContentType::YouTubeShort->requiresMedia())->toBeTrue();
    expect(ContentType::PinterestPin->requiresMedia())->toBeTrue();
    expect(ContentType::LinkedInPost->requiresMedia())->toBeFalse();
    expect(ContentType::XPost->requiresMedia())->toBeFalse();
    expect(ContentType::ThreadsPost->requiresMedia())->toBeFalse();
    expect(ContentType::BlueskyPost->requiresMedia())->toBeFalse();
    expect(ContentType::MastodonPost->requiresMedia())->toBeFalse();
});

test('media rules keep editor parity for gif and requires_media flags', function (): void {
    expect(ContentType::DiscordMessage->acceptsGif())->toBeTrue();
    expect(ContentType::TelegramPost->acceptsGif())->toBeTrue();
    expect(ContentType::LinkedInPost->acceptsGif())->toBeTrue();
    expect(ContentType::LinkedInPagePost->acceptsGif())->toBeTrue();
    expect(ContentType::InstagramFeed->mediaRules()['requires_media'])->toBeTrue();
    expect(ContentType::DiscordMessage->mediaRules()['accepts_gif'])->toBeTrue();
});

/**
 * Lock the flags / limits that used to live in the Vue CONTENT_TYPE_RULES map
 * so a future centralization drift cannot silently flip editor behavior again.
 * Byte caps are the post-clamp values (min(platform, trypost.media hard limit)).
 */
test('media rules preserve pre-centralization editor limits for mapped types', function (): void {
    $mb = 1024 * 1024;
    $gb = 1024 * $mb;
    $hardImage = MediaType::Image->maxSizeInBytes();
    $hardVideo = MediaType::Video->maxSizeInBytes();
    $hardDocument = MediaType::Document->maxSizeInBytes();

    $expected = [
        'instagram_feed' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 20,
            'max_video_duration_sec' => 60,
            'max_image_bytes' => min(8 * $mb, $hardImage),
            'max_video_bytes' => min(100 * $mb, $hardVideo),
        ],
        'instagram_reel' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 1,
            'max_video_duration_sec' => 900,
            'max_video_bytes' => min(300 * $mb, $hardVideo),
        ],
        'youtube_short' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 1,
            'max_video_duration_sec' => 180,
            // Platform advertises 256GB; editor must not exceed upload hard cap.
            'max_video_bytes' => $hardVideo,
        ],
        'pinterest_pin' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 1,
            // Platform advertises 20MB; hard image cap is typically 10MB.
            'max_image_bytes' => $hardImage,
        ],
        'facebook_post' => [
            'requires_media' => false,
            'accepts_gif' => false,
            'max_files' => 10,
            'max_video_duration_sec' => 240 * 60,
            'max_video_bytes' => $hardVideo,
        ],
        'linkedin_post' => [
            'requires_media' => false,
            'accepts_gif' => true,
            'max_files' => 10,
            'max_document_bytes' => min(100 * $mb, $hardDocument),
            'max_video_bytes' => $hardVideo,
        ],
        'x_post' => [
            'requires_media' => false,
            'accepts_gif' => true,
            'accepts_mov' => true,
            'max_files' => 4,
            'max_video_duration_sec' => 20 * 60,
            'max_video_bytes' => min(8 * $gb, $hardVideo),
        ],
        'bluesky_post' => [
            'requires_media' => false,
            'accepts_gif' => true,
            'accepts_mov' => true,
            'max_files' => 4,
            'max_video_duration_sec' => 10 * 60,
            // Lexicon maxSize is decimal bytes, not MiB. Images are not capped: the publisher re-encodes them under the blob limit.
            'max_image_bytes' => null,
            'max_video_bytes' => min(300_000_000, $hardVideo),
        ],
        'discord_message' => [
            'requires_media' => false,
            'accepts_gif' => true,
            'accepts_mov' => true,
            'max_files' => 10,
            'max_image_bytes' => min(20 * $mb, $hardImage),
            'max_video_bytes' => min(20 * $mb, $hardVideo),
        ],
        'telegram_post' => [
            'requires_media' => false,
            'accepts_gif' => true,
            'accepts_mov' => true,
            'max_files' => 10,
            'max_image_bytes' => min(5 * $mb, $hardImage),
            'max_video_bytes' => min(20 * $mb, $hardVideo),
        ],
        'tiktok_video' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 1,
            'max_video_duration_sec' => 10 * 60,
            'max_video_bytes' => min(4 * $gb, $hardVideo),
        ],
        'tiktok_photo' => [
            'requires_media' => true,
            'accepts_gif' => false,
            'max_files' => 35,
            'max_image_bytes' => min(20 * $mb, $hardImage),
        ],
    ];

    foreach ($expected as $type => $fields) {
        $rules = ContentType::from($type)->mediaRules();

        foreach ($fields as $key => $value) {
            expect($rules[$key])->toBe($value, "{$type}.{$key}");
        }
    }
});

test('media byte caps never exceed the global upload hard limits', function (): void {
    $hardImage = MediaType::Image->maxSizeInBytes();
    $hardVideo = MediaType::Video->maxSizeInBytes();
    $hardDocument = MediaType::Document->maxSizeInBytes();

    foreach (ContentType::cases() as $type) {
        $image = $type->maxImageBytes();
        $video = $type->maxVideoBytes();
        $document = $type->maxDocumentBytes();

        if ($image !== null) {
            expect($image)->toBeLessThanOrEqual($hardImage, "{$type->value}.max_image_bytes");
        }

        if ($video !== null) {
            expect($video)->toBeLessThanOrEqual($hardVideo, "{$type->value}.max_video_bytes");
        }

        if ($document !== null) {
            expect($document)->toBeLessThanOrEqual($hardDocument, "{$type->value}.max_document_bytes");
        }
    }

    expect(ContentType::YouTubeShort->maxVideoBytes())->toBe($hardVideo)
        ->and(ContentType::PinterestPin->maxImageBytes())->toBe($hardImage)
        ->and(ContentType::FacebookPost->maxVideoBytes())->toBe($hardVideo);
});

test('bluesky caps use the lexicon decimal byte values, not mebibytes', function (): void {
    config()->set('trypost.media.max_size_mb.image', 1024);
    config()->set('trypost.media.max_size_mb.video', 4096);

    expect(ContentType::BlueskyPost->maxVideoBytes())->toBe(300_000_000)
        ->and(ContentType::BlueskyPost->maxVideoBytes())->toBeLessThan(300 * 1024 * 1024);
});

test('bluesky leaves the original image uncapped because the publisher re-encodes it under the 2 MB blob limit', function (): void {
    expect(ContentType::BlueskyPost->maxImageBytes())->toBeNull();
});

test('bluesky publisher skip threshold is never below the advertised video cap', function (): void {
    // Otherwise a video the editor accepted would silently publish as text.
    expect((int) config('trypost.platforms.bluesky.video_max_bytes'))
        ->toBeGreaterThanOrEqual(ContentType::BlueskyPost->maxVideoBytes());
});

test('can get content types for platform', function (): void {
    $instagramTypes = ContentType::forPlatform(Platform::Instagram);

    expect($instagramTypes)->toContain(ContentType::InstagramFeed);
    expect($instagramTypes)->toContain(ContentType::InstagramReel);
    expect($instagramTypes)->toContain(ContentType::InstagramStory);
    expect($instagramTypes)->not->toContain(ContentType::LinkedInPost);
});

test('can get default content type for platform', function (): void {
    expect(ContentType::defaultFor(Platform::Instagram))->toBe(ContentType::InstagramFeed);
    expect(ContentType::defaultFor(Platform::LinkedIn))->toBe(ContentType::LinkedInPost);
    expect(ContentType::defaultFor(Platform::YouTube))->toBe(ContentType::YouTubeShort);
    expect(ContentType::defaultFor(Platform::X))->toBe(ContentType::XPost);
    expect(ContentType::defaultFor(Platform::TikTok))->toBe(ContentType::TikTokVideo);
    expect(ContentType::defaultFor(Platform::Pinterest))->toBe(ContentType::PinterestPin);
    expect(ContentType::defaultFor(Platform::Bluesky))->toBe(ContentType::BlueskyPost);
    expect(ContentType::defaultFor(Platform::Mastodon))->toBe(ContentType::MastodonPost);
    expect(ContentType::defaultFor(Platform::LinkedInPage))->toBe(ContentType::LinkedInPagePost);
    expect(ContentType::defaultFor(Platform::Facebook))->toBe(ContentType::FacebookPost);
    expect(ContentType::defaultFor(Platform::Threads))->toBe(ContentType::ThreadsPost);
});

test('content type has complete descriptions', function (): void {
    expect(ContentType::TikTokVideo->description())->toContain('video');
    expect(ContentType::XPost->description())->toContain('Tweet');
    expect(ContentType::ThreadsPost->description())->toContain('Text post');
    expect(ContentType::PinterestPin->description())->toContain('image pin');
    expect(ContentType::PinterestVideoPin->description())->toContain('Video pin');
    expect(ContentType::PinterestCarousel->description())->toContain('carousel');
    expect(ContentType::BlueskyPost->description())->toContain('images');
    expect(ContentType::MastodonPost->description())->toContain('media');
});

test('pinterest video pin supports video', function (): void {
    expect(ContentType::PinterestVideoPin->supportsVideo())->toBeTrue();
    expect(ContentType::PinterestVideoPin->supportsImage())->toBeFalse();
});

test('bluesky and mastodon support video', function (): void {
    expect(ContentType::BlueskyPost->supportsVideo())->toBeTrue();
    expect(ContentType::MastodonPost->supportsVideo())->toBeTrue();
});

test('linkedin post content types accept images, videos and documents but never mixed', function (): void {
    foreach ([ContentType::LinkedInPost, ContentType::LinkedInPagePost] as $type) {
        expect($type->supportsImage())->toBeTrue();
        expect($type->supportsVideo())->toBeTrue();
        expect($type->supportsDocument())->toBeTrue();
        expect($type->supportsMixedMedia())->toBeFalse();
        expect($type->requiresMedia())->toBeFalse();
        expect($type->maxMediaCount())->toBe(10);
    }
});

test('only linkedin post content types support documents', function (): void {
    expect(ContentType::LinkedInPost->supportsDocument())->toBeTrue();
    expect(ContentType::LinkedInPagePost->supportsDocument())->toBeTrue();
    expect(ContentType::InstagramFeed->supportsDocument())->toBeFalse();
    expect(ContentType::XPost->supportsDocument())->toBeFalse();
});

test('linkedin exposes a single post content type per account kind', function (): void {
    expect(ContentType::forPlatform(Platform::LinkedIn))->toHaveCount(1)->toContain(ContentType::LinkedInPost);
    expect(ContentType::forPlatform(Platform::LinkedInPage))->toHaveCount(1)->toContain(ContentType::LinkedInPagePost);
});

test('google business post maps to the google business platform', function (): void {
    expect(ContentType::GoogleBusinessPost->platform())->toBe(Platform::GoogleBusiness);
});

test('google business post media rules allow at most one image, no video', function (): void {
    expect(ContentType::GoogleBusinessPost->maxMediaCount())->toBe(1);
    expect(ContentType::GoogleBusinessPost->supportsVideo())->toBeFalse();
    expect(ContentType::GoogleBusinessPost->supportsImage())->toBeTrue();
    expect(ContentType::GoogleBusinessPost->supportsDocument())->toBeFalse();
    expect(ContentType::GoogleBusinessPost->acceptsGif())->toBeFalse();
    expect(ContentType::GoogleBusinessPost->requiresMedia())->toBeFalse();
});

test('google business post is the default content type for the platform', function (): void {
    expect(ContentType::defaultFor(Platform::GoogleBusiness))->toBe(ContentType::GoogleBusinessPost);
});

test('media rules carry crop presets and editor tab availability', function (): void {
    expect(ContentType::InstagramFeed->mediaRules())->toMatchArray([
        'supports_alt_text' => true,
        'supports_user_tags' => true,
        'supports_video_cover' => true,
        'crop_presets' => ['3:4', '4:5', '1:1', '1.91:1'],
    ]);

    expect(ContentType::InstagramStory->mediaRules()['supports_user_tags'])->toBeFalse();

    expect(ContentType::TikTokPhoto->mediaRules())->toMatchArray([
        'supports_alt_text' => false,
        'crop_presets' => ['4:3', '16:9', '9:16', '1:1'],
    ]);

    expect(ContentType::TikTokVideo->mediaRules())->toMatchArray([
        'supports_alt_text' => false,
        'supports_video_cover' => true,
    ]);

    expect(ContentType::XPost->mediaRules())->toMatchArray([
        'supports_alt_text' => true,
        'supports_user_tags' => false,
        'supports_video_cover' => false,
        'crop_presets' => ['1:1', '4:3', '16:9', '2:1'],
    ]);

    expect(ContentType::GoogleBusinessPost->mediaRules()['supports_alt_text'])->toBeFalse();
    expect(ContentType::defaultCropPresets())->toBe([CropPreset::Square, CropPreset::Portrait9x16]);
});

test('crop presets are non-empty and never repeat', function (ContentType $type): void {
    $presets = CropPreset::valuesOf($type->cropPresets());

    expect($presets)->not->toBeEmpty()
        ->and($presets)->toBe(array_values(array_unique($presets)));
})->with(ContentType::cases());

test('media rules carry the documented pixel limits and the platform label', function (): void {
    expect(ContentType::GoogleBusinessPost->mediaRules())->toMatchArray([
        'platform_label' => 'Google Business',
        'image_min_width' => 250,
        'image_min_height' => 250,
        'image_max_width' => null,
        'image_max_height' => null,
    ]);

    expect(ContentType::XPost->imageDimensionBounds())->toBeNull()
        ->and(ContentType::XPost->mediaRules()['image_max_width'])->toBeNull();
});

test('threads and telegram carry their documented hard aspect ratio limits for still images only', function (): void {
    expect(ContentType::ThreadsPost->aspectRatioBounds(MediaType::Image))->toBe(['min' => 0.1, 'max' => 10.0])
        ->and(ContentType::TelegramPost->aspectRatioBounds(MediaType::Image))->toBe(['min' => 0.05, 'max' => 20.0])
        ->and(ContentType::TelegramPost->aspectRatioBounds(MediaType::Image, isGif: true))->toBeNull()
        ->and(ContentType::ThreadsPost->aspectRatioBounds(MediaType::Video))->toBeNull()
        ->and(ContentType::XPost->aspectRatioBounds(MediaType::Image))->toBeNull();
});

test('video aspect ratio bounds are the ranges each network documents as accepted', function (ContentType $type, ?array $bounds): void {
    expect($type->aspectRatioBounds(MediaType::Video))->toBe($bounds);
})->with([
    'instagram feed video (published as a reel)' => [ContentType::InstagramFeed, ['min' => 0.01, 'max' => 10.0]],
    'instagram reel' => [ContentType::InstagramReel, ['min' => 0.01, 'max' => 10.0]],
    'instagram story' => [ContentType::InstagramStory, ['min' => 0.1, 'max' => 10.0]],
    'facebook reel' => [ContentType::FacebookReel, ['min' => 0.5, 'max' => 0.6]],
    'facebook story' => [ContentType::FacebookStory, ['min' => 0.5, 'max' => 0.6]],
    'youtube short' => [ContentType::YouTubeShort, ['min' => 0.01, 'max' => 1.0]],
    'tiktok video' => [ContentType::TikTokVideo, null],
    'pinterest video pin' => [ContentType::PinterestVideoPin, null],
    'threads' => [ContentType::ThreadsPost, null],
    'linkedin' => [ContentType::LinkedInPost, null],
    'x' => [ContentType::XPost, null],
    'bluesky' => [ContentType::BlueskyPost, null],
]);

test('a post type that takes no media advertises no media capability', function (ContentType $type): void {
    expect($type->maxMediaCount())->toBe(0)
        ->and($type->acceptsGif())->toBeFalse()
        ->and($type->maxImageBytes())->toBeNull()
        ->and($type->maxVideoBytes())->toBeNull()
        ->and($type->maxDocumentBytes())->toBeNull()
        ->and($type->maxVideoDurationSec())->toBeNull()
        ->and($type->preferredImageDimensions())->toBe(ContentType::ThreadsGhostPost->preferredImageDimensions());
})->with([
    'x poll' => [ContentType::XPoll],
    'mastodon poll' => [ContentType::MastodonPoll],
    'threads poll' => [ContentType::ThreadsPoll],
    'threads ghost post' => [ContentType::ThreadsGhostPost],
]);

test('a poll type names its network\'s poll rules', function (ContentType $type, string $poll): void {
    expect($type->poll())->toBe($poll)
        ->and($type->isPoll())->toBeTrue();
})->with([
    'x poll' => [ContentType::XPoll, XPoll::class],
    'mastodon poll' => [ContentType::MastodonPoll, MastodonPoll::class],
    'threads poll' => [ContentType::ThreadsPoll, ThreadsPoll::class],
]);

test('every other type has no poll rules', function (): void {
    $withPoll = collect(ContentType::cases())->filter(fn (ContentType $type): bool => filled($type->poll()))->values()->all();

    expect($withPoll)->toEqualCanonicalizing([ContentType::XPoll, ContentType::MastodonPoll, ContentType::ThreadsPoll])
        ->and(ContentType::MastodonPost->isPoll())->toBeFalse()
        ->and(ContentType::ThreadsPost->isPoll())->toBeFalse();
});

test('a post type is compatible with the platforms it can go to', function (): void {
    expect(ContentType::InstagramReel->isCompatibleWith(Platform::Instagram))->toBeTrue()
        ->and(ContentType::InstagramReel->isCompatibleWith(Platform::InstagramFacebook))->toBeTrue()
        ->and(ContentType::InstagramReel->isCompatibleWith(Platform::Facebook))->toBeFalse()
        ->and(ContentType::XPoll->isCompatibleWith(Platform::X))->toBeTrue()
        ->and(ContentType::XPoll->isCompatibleWith(Platform::Bluesky))->toBeFalse();
});

test('a linkedin comment is a reply type no post can take', function (): void {
    expect(ContentType::forPlatform(Platform::LinkedIn))->not->toContain(ContentType::LinkedInComment)
        ->and(ContentType::forPlatform(Platform::LinkedInPage))->not->toContain(ContentType::LinkedInComment)
        ->and(ContentType::LinkedInComment->isCompatibleWith(Platform::LinkedIn))->toBeFalse()
        ->and(ContentType::LinkedInComment->isCompatibleWith(Platform::LinkedInPage))->toBeFalse()
        ->and(ContentType::LinkedInComment->maxMediaCount())->toBe(0)
        ->and(ContentType::LinkedInComment->supportsImage())->toBeFalse()
        ->and(ContentType::LinkedInComment->supportsVideo())->toBeFalse()
        ->and(ContentType::LinkedInComment->supportsDocument())->toBeFalse()
        ->and(ContentType::LinkedInComment->requiresMedia())->toBeFalse();
});

test('an instagram comment is a text-only reply type no post can take', function (Platform $platform): void {
    expect(ContentType::forPlatform($platform))->not->toContain(ContentType::InstagramComment)
        ->and(ContentType::InstagramComment->isCompatibleWith($platform))->toBeFalse()
        ->and(ContentType::InstagramComment->isComment())->toBeTrue()
        ->and(ContentType::InstagramComment->maxMediaCount())->toBe(0)
        ->and(ContentType::InstagramComment->supportsImage())->toBeFalse()
        ->and(ContentType::InstagramComment->supportsVideo())->toBeFalse()
        ->and(ContentType::InstagramComment->supportsDocument())->toBeFalse()
        ->and(ContentType::InstagramComment->requiresMedia())->toBeFalse();
})->with([Platform::Instagram, Platform::InstagramFacebook]);

test('an instagram account connected through facebook gets the same post types as instagram', function (): void {
    expect(ContentType::forPlatform(Platform::InstagramFacebook))->toBe(ContentType::forPlatform(Platform::Instagram))
        ->and(array_values(ContentType::forPlatform(Platform::Instagram)))->toBe([ContentType::InstagramFeed, ContentType::InstagramReel, ContentType::InstagramStory]);
});

test('a type without images lists no alt text and a type without video accepts no mov', function (ContentType $type): void {
    if (! $type->supportsImage()) {
        expect($type->supportsImageAltText())->toBeFalse();
    }

    if (! $type->supportsVideo()) {
        expect($type->acceptsMov())->toBeFalse();
    }

    expect($type->toListingArray($type->platform()))->toMatchArray([
        'accepts_mov' => $type->acceptsMov(),
        'supports_alt_text' => $type->supportsImageAltText(),
        'supports_video_alt_text' => $type->supportsVideoAltText(),
    ]);
})->with(ContentType::cases());

test('only bluesky, mastodon, threads and discord take alt text on a video', function (ContentType $type): void {
    $expected = in_array($type, [ContentType::BlueskyPost, ContentType::MastodonPost, ContentType::ThreadsPost, ContentType::DiscordMessage], true);

    expect($type->supportsVideoAltText())->toBe($expected)
        ->and($type->mediaRules()['supports_video_alt_text'])->toBe($expected);
})->with(ContentType::cases());

test('a facebook feed video and reel take a frame or an image as their cover', function (): void {
    expect(ContentType::FacebookPost->mediaRules())->toMatchArray([
        'supports_video_cover' => false,
        'supports_custom_video_cover' => true,
    ])->and(ContentType::FacebookReel->mediaRules())->toMatchArray([
        'supports_video_cover' => false,
        'supports_custom_video_cover' => true,
    ])->and(ContentType::FacebookStory->supportsCustomVideoCover())->toBeFalse();
});

test('a facebook reel takes no cover while the reel cover is off, and the feed video still does', function (): void {
    config(['trypost.platforms.facebook.scopes' => ['public_profile', 'pages_show_list', 'pages_read_engagement', 'pages_manage_posts']]);

    expect(ContentType::FacebookReel->supportsCustomVideoCover())->toBeFalse()
        ->and(ContentType::FacebookPost->supportsCustomVideoCover())->toBeTrue();
});
