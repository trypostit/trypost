<?php

declare(strict_types=1);

use App\Enums\Media\Type as MediaType;
use App\Enums\PostPlatform\ContentType;
use App\Rules\ContentTypeCompatibleWithMedia;
use Illuminate\Support\Number;

function runMediaRule(string $contentType, array $media): array
{
    $errors = [];
    $rule = (new ContentTypeCompatibleWithMedia)->setData(['media' => $media]);
    $rule->validate('content_type', $contentType, function (string $message) use (&$errors): void {
        $errors[] = $message;
    });

    return $errors;
}

test('passes when content type does not require media and none provided', function (): void {
    expect(runMediaRule(ContentType::LinkedInPost->value, []))->toBe([]);
    expect(runMediaRule(ContentType::FacebookPost->value, []))->toBe([]);
    expect(runMediaRule(ContentType::XPost->value, []))->toBe([]);
});

test('fails when content type requires media and none provided', function (): void {
    $errors = runMediaRule(ContentType::InstagramReel->value, []);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toBe('Please include an image or video.');
});

test('fails when content type does not support images and an image is present', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']];

    $errors = runMediaRule(ContentType::TikTokVideo->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('accepts only videos');
});

test('fails when content type does not support video and a video is present', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4']];

    $errors = runMediaRule(ContentType::PinterestPin->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('does not accept videos');
});

test('youtube short rejects images', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']];

    $errors = runMediaRule(ContentType::YouTubeShort->value, $media);

    expect($errors[0])->toContain('accepts only videos');
});

test('passes when image-only content type receives an image', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/png']];

    expect(runMediaRule(ContentType::PinterestPin->value, $media))->toBe([]);
});

test('passes when video-only content type receives a video', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4']];

    expect(runMediaRule(ContentType::TikTokVideo->value, $media))->toBe([]);
    expect(runMediaRule(ContentType::YouTubeShort->value, $media))->toBe([]);
    expect(runMediaRule(ContentType::InstagramReel->value, $media))->toBe([]);
    expect(runMediaRule(ContentType::FacebookStory->value, $media))->toBe([]);
});

test('facebook story accepts images', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']];

    expect(runMediaRule(ContentType::FacebookStory->value, $media))->toBe([]);
});

test('facebook story still takes a single image or video', function (): void {
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
    ];

    expect(runMediaRule(ContentType::FacebookStory->value, $media))->toHaveCount(1);
});

test('instagram story accepts images', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']];

    expect(runMediaRule(ContentType::InstagramStory->value, $media))->toBe([]);
});

test('detects media type from mime when type field is missing', function (): void {
    $media = [['mime_type' => 'image/jpeg']];

    $errors = runMediaRule(ContentType::TikTokVideo->value, $media);

    expect($errors)->toHaveCount(1);
});

test('detects media type from the filename when both type and mime are missing', function (): void {
    // Same fallback as MediaItem::fromArray(): a video is measured against the video cap, not the image one.
    $overVideoCap = ContentType::MastodonPost->maxVideoBytes() + 1;

    $byPath = runMediaRule(ContentType::MastodonPost->value, [['path' => 'medias/clip.mp4', 'size' => $overVideoCap]]);
    $byName = runMediaRule(ContentType::MastodonPost->value, [['original_filename' => 'Clip.MOV', 'size' => $overVideoCap]]);
    $imageOnly = runMediaRule(ContentType::TikTokVideo->value, [['path' => 'medias/photo.png']]);

    expect($byPath)->toHaveCount(1)->and($byPath[0])->toContain('Video exceeds')
        ->and($byName)->toHaveCount(1)->and($byName[0])->toContain('Video exceeds')
        ->and($imageOnly)->toHaveCount(1)->and($imageOnly[0])->toContain('accepts only videos');
});

test('an explicit type wins over a contradicting mime', function (): void {
    // Mirrors classify() in mediaType.ts: the server-assigned type is trusted first.
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'video/mp4']];

    expect(runMediaRule(ContentType::TikTokVideo->value, $media))->toHaveCount(1)
        ->and(runMediaRule(ContentType::InstagramStory->value, $media))->toBe([]);
});

test('bluesky rejects an image and a video in the same post', function (): void {
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
        ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'],
    ];

    $errors = runMediaRule(ContentType::BlueskyPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain("can't be combined in the same post");
});

test('bluesky still accepts an image-only or video-only post', function (): void {
    $image = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']];
    $video = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4']];

    expect(runMediaRule(ContentType::BlueskyPost->value, $image))->toBe([]);
    expect(runMediaRule(ContentType::BlueskyPost->value, $video))->toBe([]);
});

test('bluesky accepts a mov video', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/quicktime']];

    expect(runMediaRule(ContentType::BlueskyPost->value, $media))->toBe([]);
});

test('bluesky accepts a mov video identified only by filename', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mov']];

    expect(runMediaRule(ContentType::BlueskyPost->value, $media))->toBe([]);
});

test('x still accepts a mov video', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/quicktime']];

    expect(runMediaRule(ContentType::XPost->value, $media))->toBe([]);
});

test('a gif is rejected on content types that do not accept gifs', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/gif']];

    foreach ([ContentType::InstagramFeed, ContentType::PinterestPin, ContentType::FacebookPost, ContentType::GoogleBusinessPost] as $type) {
        $errors = runMediaRule($type->value, $media);

        expect($errors)->toHaveCount(1, $type->value);
        expect($errors[0])->toContain('does not accept GIF');
    }
});

test('a gif passes on content types that accept gifs', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/gif']];

    foreach ([ContentType::XPost, ContentType::BlueskyPost, ContentType::MastodonPost, ContentType::DiscordMessage, ContentType::TelegramPost] as $type) {
        expect(runMediaRule($type->value, $media))->toBe([], $type->value);
    }
});

test('an image over the content type cap is rejected by size', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg', 'size' => 5 * 1024 * 1024 + 1]];

    $errors = runMediaRule(ContentType::XPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('Image exceeds the');
    expect($errors[0])->toContain('5 MB');
});

test('a kind violation is reported alone and is not overwritten by a size violation on the same item', function (): void {
    // A 6 MB GIF on a Facebook post breaks two rules; the root cause ("does not accept GIF") must be the one message.
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/gif', 'size' => 6 * 1024 * 1024]];

    $errors = runMediaRule(ContentType::FacebookPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('GIF');
});

dataset('linkedin content types', [
    'profile' => [ContentType::LinkedInPost],
    'page' => [ContentType::LinkedInPagePost],
]);

test('linkedin accepts an animated gif within its image cap', function (ContentType $type): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/gif', 'size' => 2 * 1024 * 1024]];

    expect(runMediaRule($type->value, $media))->toBe([]);
})->with('linkedin content types');

test('a linkedin gif over the 5 MB image cap is refused for its size, not for being a gif', function (ContentType $type): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/gif', 'size' => 6 * 1024 * 1024]];

    expect(runMediaRule($type->value, $media))
        ->toBe([__('posts.form.warnings.image_too_large', ['max' => Number::fileSize(5 * 1024 * 1024), 'current' => Number::fileSize(6 * 1024 * 1024, 1)])]);
})->with('linkedin content types');

test('linkedin takes a gif next to other images, but never next to a video', function (ContentType $type): void {
    $gif = ['type' => MediaType::Image->value, 'mime_type' => 'image/gif'];

    expect(runMediaRule($type->value, [$gif, ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg']]))->toBe([])
        ->and(runMediaRule($type->value, [$gif, ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4']]))->toBe([__('posts.form.warnings.no_mixed_media')]);
})->with('linkedin content types');

test('an item that cannot be classified is not measured against any cap', function (): void {
    // An API `url`-only entry before download: no type, mime or filename, but a stray size.
    $media = [['url' => 'https://example.com/asset', 'size' => 999_999_999]];

    expect(runMediaRule(ContentType::XPost->value, $media))->toBe([]);
});

test('bluesky does not cap the original image because the publisher re-encodes it under the blob limit', function (): void {
    // A phone JPEG well over Bluesky's 2 MB blob limit published fine before caps existed; it must still schedule.
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg', 'size' => 8 * 1024 * 1024]];

    expect(runMediaRule(ContentType::BlueskyPost->value, $media))->toBe([]);
});

test('decimal caps are reported in decimal units for both the cap and the file', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'size' => 305_000_000]];

    $errors = runMediaRule(ContentType::BlueskyPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('300 MB limit for this post type (yours is 305.0 MB)');
});

test('binary caps keep binary units', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'size' => 320 * 1024 * 1024]];

    $errors = runMediaRule(ContentType::InstagramReel->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('300 MB limit for this post type (yours is 320.0 MB)');
});

test('an image exactly at the content type cap passes', function (): void {
    $media = [['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg', 'size' => 5 * 1024 * 1024]];

    expect(runMediaRule(ContentType::XPost->value, $media))->toBe([]);
});

test('a video over the content type cap is rejected by size', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'size' => 300 * 1024 * 1024 + 1]];

    $errors = runMediaRule(ContentType::InstagramReel->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('Video exceeds the');
});

test('a pdf over the content type cap is rejected by size', function (): void {
    $max = ContentType::LinkedInPost->maxDocumentBytes();
    $media = [['type' => MediaType::Document->value, 'mime_type' => 'application/pdf', 'size' => $max + 1]];

    $errors = runMediaRule(ContentType::LinkedInPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('PDF exceeds the');
});

test('media without a size is not checked against byte caps', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4']];

    expect(runMediaRule(ContentType::InstagramReel->value, $media))->toBe([]);
});

test('a video longer than the content type cap is rejected by duration', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'meta' => ['duration' => 61.4]]];

    $errors = runMediaRule(ContentType::InstagramStory->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('allows up to 1min');
    expect($errors[0])->toContain('Video is 1min 2s long');
});

test('a video within the duration cap passes and a video without duration is not checked', function (): void {
    $within = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'meta' => ['duration' => 60]]];
    $unknown = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'meta' => []]];

    expect(runMediaRule(ContentType::InstagramStory->value, $within))->toBe([]);
    expect(runMediaRule(ContentType::InstagramStory->value, $unknown))->toBe([]);
});

test('duration is ignored on content types without a duration cap', function (): void {
    $media = [['type' => MediaType::Video->value, 'mime_type' => 'video/mp4', 'meta' => ['duration' => 3 * 60 * 60]]];

    expect(ContentType::DiscordMessage->maxVideoDurationSec())->toBeNull();
    expect(runMediaRule(ContentType::DiscordMessage->value, $media))->toBe([]);
});

test('bluesky rejects an animated gif combined with a video', function (): void {
    // A GIF counts as an image, so gif + video is still mixed media.
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/gif'],
        ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'],
    ];

    $errors = runMediaRule(ContentType::BlueskyPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain("can't be combined in the same post");
});

test('a mixed-media content type accepts an image and a video together', function (): void {
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
        ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'],
    ];

    expect(runMediaRule(ContentType::DiscordMessage->value, $media))->toBe([]);
});

test('linkedin post accepts a pdf on its own', function (): void {
    $media = [['type' => MediaType::Document->value, 'mime_type' => 'application/pdf']];

    expect(runMediaRule(ContentType::LinkedInPost->value, $media))->toBe([]);
    expect(runMediaRule(ContentType::LinkedInPagePost->value, $media))->toBe([]);
});

test('linkedin post detects a pdf from mime when type field is missing', function (): void {
    $media = [['mime_type' => 'application/pdf']];

    expect(runMediaRule(ContentType::LinkedInPost->value, $media))->toBe([]);
});

test('a pdf must be the only attachment on linkedin', function (): void {
    $media = [
        ['type' => MediaType::Document->value, 'mime_type' => 'application/pdf'],
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
    ];

    $errors = runMediaRule(ContentType::LinkedInPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('must be posted on its own');
});

test('linkedin rejects mixing an image and a video', function (): void {
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
        ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'],
    ];

    $errors = runMediaRule(ContentType::LinkedInPost->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain("can't be combined in the same post");
});

test('a pdf is rejected on content types that do not support documents', function (ContentType $type): void {
    $media = [['type' => MediaType::Document->value, 'mime_type' => 'application/pdf']];

    $errors = runMediaRule($type->value, $media);

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('does not accept PDF documents');
})->with([
    ContentType::XPost,
    ContentType::GoogleBusinessPost,
]);

test('falls back to stored media when the request omits the media key', function (): void {
    // A PDF fallback on a document-capable type passes.
    $errors = [];
    (new ContentTypeCompatibleWithMedia([['type' => 'document', 'mime_type' => 'application/pdf']]))
        ->setData([]) // no 'media' key in the request -> use the fallback
        ->validate('content_type', ContentType::LinkedInPost->value, function (string $message) use (&$errors): void {
            $errors[] = $message;
        });

    expect($errors)->toBe([]);

    // The same PDF fallback on X (no document support) is rejected — proving the fallback is used.
    $xErrors = [];
    (new ContentTypeCompatibleWithMedia([['type' => 'document', 'mime_type' => 'application/pdf']]))
        ->setData([])
        ->validate('content_type', ContentType::XPost->value, function (string $message) use (&$xErrors): void {
            $xErrors[] = $message;
        });

    expect($xErrors)->toHaveCount(1);
    expect($xErrors[0])->toContain('does not accept PDF documents');
});

test('request media takes precedence over the stored fallback', function (): void {
    // Fallback is a lone PDF (would pass), but the request carries a PDF + image,
    // which must be rejected — proving the request media is used over the fallback.
    $errors = [];
    (new ContentTypeCompatibleWithMedia([['type' => 'document', 'mime_type' => 'application/pdf']]))
        ->setData(['media' => [
            ['type' => 'document', 'mime_type' => 'application/pdf'],
            ['type' => 'image', 'mime_type' => 'image/jpeg'],
        ]])
        ->validate('content_type', ContentType::LinkedInPost->value, function (string $message) use (&$errors): void {
            $errors[] = $message;
        });

    expect($errors)->toHaveCount(1);
    expect($errors[0])->toContain('must be posted on its own');
});

test('does nothing for invalid content type values', function (): void {
    expect(runMediaRule('not_a_real_content_type', []))->toBe([]);
});

test('pinterest content types accept only the media their pin type is made of', function (ContentType $type, array $media, bool $passes): void {
    expect(runMediaRule($type->value, $media) === [])->toBe($passes);
})->with([
    'photo pin with one image' => [ContentType::PinterestPin, [['type' => 'image', 'mime_type' => 'image/jpeg']], true],
    'photo pin without media' => [ContentType::PinterestPin, [], false],
    'video pin with a video' => [ContentType::PinterestVideoPin, [['type' => 'video', 'mime_type' => 'video/mp4']], true],
    'video pin with an image' => [ContentType::PinterestVideoPin, [['type' => 'image', 'mime_type' => 'image/jpeg']], false],
    'carousel with two images' => [ContentType::PinterestCarousel, array_fill(0, 2, ['type' => 'image', 'mime_type' => 'image/png']), true],
    'carousel with five images' => [ContentType::PinterestCarousel, array_fill(0, 5, ['type' => 'image', 'mime_type' => 'image/png']), true],
    'carousel with a video' => [ContentType::PinterestCarousel, [['type' => 'image', 'mime_type' => 'image/png'], ['type' => 'video', 'mime_type' => 'video/mp4']], false],
]);

test('tiktok never mixes photos and a video', function (ContentType $contentType): void {
    $media = [
        ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'],
        ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'],
    ];

    expect(runMediaRule($contentType->value, $media))->toBe([__('posts.form.warnings.no_mixed_media')]);
})->with([ContentType::TikTokVideo, ContentType::TikTokPhoto]);

test('a content type rejects more files than it takes', function (): void {
    $video = ['type' => MediaType::Video->value, 'mime_type' => 'video/mp4'];

    expect(runMediaRule(ContentType::TikTokVideo->value, [$video, $video]))
        ->toBe([__('posts.form.warnings.max_files_exceeded', ['max' => 1, 'current' => 2])])
        ->and(runMediaRule(ContentType::TikTokVideo->value, [$video]))->toBe([]);
});

test('a tiktok photo post takes up to 35 photos', function (): void {
    $photo = ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'];

    expect(runMediaRule(ContentType::TikTokPhoto->value, array_fill(0, 35, $photo)))->toBe([])
        ->and(runMediaRule(ContentType::TikTokPhoto->value, array_fill(0, 36, $photo)))
        ->toBe([__('posts.form.warnings.max_files_exceeded', ['max' => 35, 'current' => 36])]);
});

test('instagram feed accepts a carousel of 20 items and refuses 21', function (): void {
    $image = ['type' => MediaType::Image->value, 'mime_type' => 'image/jpeg'];

    expect(runMediaRule(ContentType::InstagramFeed->value, array_fill(0, 20, $image)))->toBe([]);

    $errors = runMediaRule(ContentType::InstagramFeed->value, array_fill(0, 21, $image));

    expect($errors)->toBe([trans('posts.form.warnings.max_files_exceeded', ['max' => 20, 'current' => 21])]);
});
