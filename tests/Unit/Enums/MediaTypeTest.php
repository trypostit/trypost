<?php

declare(strict_types=1);

use App\Enums\Media\Type;
use App\Support\HeicConverter;

test('media type has correct values', function (): void {
    expect(Type::Image->value)->toBe('image');
    expect(Type::Video->value)->toBe('video');
    expect(Type::Document->value)->toBe('document');
});

test('media type has allowed mime types', function (): void {
    expect(Type::Image->allowedMimeTypes())->toContain('image/jpeg', 'image/png');
    expect(Type::Video->allowedMimeTypes())->toContain('video/mp4', 'video/quicktime');
    expect(Type::Document->allowedMimeTypes())->toBe(['application/pdf']);
});

test('media type document accepts only the pdf extension', function (): void {
    expect(Type::Document->extensions())->toBe(['pdf']);
});

test('media type max size in mb is read from config', function (): void {
    config(['trypost.media.max_size_mb.image' => 10]);
    config(['trypost.media.max_size_mb.video' => 1024]);

    expect(Type::Image->maxSizeInMb())->toBe(10);
    expect(Type::Video->maxSizeInMb())->toBe(1024);
});

test('media type exposes derived size units', function (): void {
    config(['trypost.media.max_size_mb.video' => 1024]);

    expect(Type::Video->maxSizeInKb())->toBe(1024 * 1024);
    expect(Type::Video->maxSizeInBytes())->toBe(1024 * 1024 * 1024);
});

test('media type resolves from mime', function (): void {
    expect(Type::fromMime('image/jpeg'))->toBe(Type::Image);
    expect(Type::fromMime('video/mp4'))->toBe(Type::Video);
    expect(Type::fromMime('application/pdf'))->toBe(Type::Document);
    expect(Type::fromMime('not-a-mime'))->toBeNull();
    expect(Type::fromMime('image'))->toBeNull();
    expect(Type::fromMime('video'))->toBeNull();
});

test('media type document max size in mb is read from config', function (): void {
    config(['trypost.media.max_size_mb.document' => 100]);

    expect(Type::Document->maxSizeInMb())->toBe(100);
});

test('classify resolves the type from any matching mime, broadly', function (): void {
    expect(Type::classify('image/jpeg'))->toBe(Type::Image);
    expect(Type::classify('image/heic'))->toBe(Type::Image); // not in the upload allow-list, but still an image
    expect(Type::classify('video/quicktime'))->toBe(Type::Video);
    expect(Type::classify('video/x-msvideo'))->toBe(Type::Video); // legacy avi, still a video
    expect(Type::classify('application/pdf'))->toBe(Type::Document);
    expect(Type::classify('application/zip'))->toBeNull();
});

test('classify falls back to the file extension when the mime is missing', function (): void {
    expect(Type::classify(null, 'photo.PNG'))->toBe(Type::Image);
    expect(Type::classify(null, 'clip.mkv'))->toBe(Type::Video);
    expect(Type::classify(null, 'deck.pdf'))->toBe(Type::Document);
    expect(Type::classify(null, 'archive.zip'))->toBeNull();
    expect(Type::classify(null, null))->toBeNull();
});

test('extensions outside the upload allow-list still classify but never yield an upload mime', function (): void {
    // The Symfony registry knows these, so a stored `clip.3gp` is a video for cap/multipart purposes...
    expect(Type::classify(null, 'clip.3gp'))->toBe(Type::Video);
    expect(Type::classify(null, 'clip.flv'))->toBe(Type::Video);
    expect(Type::classify(null, 'layers.psd'))->toBe(Type::Image);
    // ...but the upload path only recognises MIMEs from the allow-list, so these get none.
    expect(Type::mimeTypeFromExtension('3gp'))->toBeNull();
    expect(Type::mimeTypeFromExtension('flv'))->toBeNull();
    expect(Type::mimeTypeFromExtension('psd'))->toBeNull();
    expect(Type::mimeTypeFromExtension('mov'))->toBe('video/quicktime');
});

test('classify prefers the mime over the extension', function (): void {
    // A mismatched extension never overrides a present, recognized mime.
    expect(Type::classify('video/mp4', 'thing.png'))->toBe(Type::Video);
    // A present but unrecognized mime resolves to null without consulting the extension.
    expect(Type::classify('application/zip', 'clip.mp4'))->toBeNull();
});

test('fromExtension classifies broadly and is case-insensitive', function (): void {
    expect(Type::fromExtension('JPG'))->toBe(Type::Image);
    expect(Type::fromExtension('webm'))->toBe(Type::Video);
    // The registry also lists `image/pdf` for .pdf; MIME order must win over case order.
    expect(Type::fromExtension('pdf'))->toBe(Type::Document);
    expect(Type::fromExtension('txt'))->toBeNull();
    expect(Type::fromExtension(null))->toBeNull();
});

test('fromExtension covers every legacy image and video extension', function (): void {
    foreach (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'heic', 'heif'] as $ext) {
        expect(Type::fromExtension($ext))->toBe(Type::Image, "expected {$ext} to be an image");
    }

    foreach (['mp4', 'mov', 'avi', 'wmv', 'webm', 'mkv', 'm4v'] as $ext) {
        expect(Type::fromExtension($ext))->toBe(Type::Video, "expected {$ext} to be a video");
    }
});

test('mimeTypeFromExtension returns the allow-listed mime, not the registry\'s first guess', function (): void {
    // The registry lists application/mp4 before video/mp4 and audio/x-ms-wmv before video/x-ms-wmv.
    expect(Type::mimeTypeFromExtension('mp4'))->toBe('video/mp4');
    expect(Type::mimeTypeFromExtension('MOV'))->toBe('video/quicktime');
    expect(Type::mimeTypeFromExtension('jpg'))->toBe('image/jpeg');
    expect(Type::mimeTypeFromExtension('pdf'))->toBe('application/pdf');

    // Classifiable but not accepted on upload — no MIME to claim.
    expect(Type::mimeTypeFromExtension('txt'))->toBeNull();
    expect(Type::mimeTypeFromExtension(null))->toBeNull();
});

test('isGif only matches the gif mime', function (): void {
    expect(Type::isGif('image/gif'))->toBeTrue();
    expect(Type::isGif('image/png'))->toBeFalse();
    expect(Type::isGif(null))->toBeFalse();
});

test('isMov matches quicktime mime or a mov extension', function (): void {
    expect(Type::isMov('video/quicktime'))->toBeTrue();
    expect(Type::isMov('video/mp4', 'clip.mov'))->toBeTrue();
    expect(Type::isMov('video/mp4', 'clip.MP4'))->toBeFalse();
    expect(Type::isMov('video/mp4'))->toBeFalse();
    expect(Type::isMov(null))->toBeFalse();
});

test('heic is on the image allow-list only while conversion is available', function (): void {
    HeicConverter::flush();

    if (HeicConverter::available()) {
        expect(Type::Image->extensions())->toContain('heic', 'heif')
            ->and(Type::Image->allowedMimeTypes())->toContain('image/heic', 'image/heif')
            ->and(Type::fromMime('image/heic'))->toBe(Type::Image)
            ->and(Type::mimeTypeFromExtension('heic'))->toBe('image/heic');
    }

    config(['trypost.media.heic_conversion' => false]);
    HeicConverter::flush();

    expect(Type::Image->extensions())->not->toContain('heic')
        ->and(Type::Image->allowedMimeTypes())->not->toContain('image/heic')
        ->and(Type::fromMime('image/heic'))->toBeNull()
        ->and(Type::mimeTypeFromExtension('heic'))->toBeNull()
        ->and(Type::classify('image/heic'))->toBe(Type::Image);
});
