<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake();
});

test('model can get media relationship', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->media())->toBeInstanceOf(MorphMany::class);
});

test('model can add media from uploaded file', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('logo.jpg', 100, 100);

    $media = $workspace->addMedia($file, 'logo');

    expect($media)->toBeInstanceOf(Media::class);
    expect($media->collection)->toBe('logo');
    expect($media->mime_type)->toBe('image/jpeg');
    expect($media->original_filename)->toBe('logo.jpg');
    Storage::assertExists($media->path);
});

test('model can get media by collection after adding', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('logo.jpg', 100, 100);
    $workspace->addMedia($file, 'logo');

    expect($workspace->getMedia('logo')->count())->toBe(1);
});

test('model can get first media from collection', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('logo.jpg', 100, 100);
    $media = $workspace->addMedia($file, 'logo');

    expect($workspace->getFirstMedia('logo')->id)->toBe($media->id);
});

test('get first media returns null when no media exists', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->getFirstMedia('logo'))->toBeNull();
});

test('model can get first media url', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('logo.jpg', 100, 100);
    $workspace->addMedia($file, 'logo');

    $url = $workspace->getFirstMediaUrl('logo');

    expect($url)->not->toBeNull();
});

test('get first media url returns default when no media exists', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->getFirstMediaUrl('logo', 'default-url'))->toBe('default-url');
});

test('get fallback avatar url returns dicebear url', function (): void {
    $user = User::factory()->create(['name' => 'John Doe']);

    $url = $user->getFallbackAvatarUrl('John Doe');

    expect($url)->toContain('api.dicebear.com');
    expect($url)->toContain('John+Doe');
});

test('adding media to single collection clears existing media', function (): void {
    $workspace = Workspace::factory()->create();
    $file1 = UploadedFile::fake()->image('logo1.jpg', 100, 100);
    $file2 = UploadedFile::fake()->image('logo2.jpg', 100, 100);

    $media1 = $workspace->addMedia($file1, 'logo');
    $media2 = $workspace->addMedia($file2, 'logo');

    expect($workspace->getMedia('logo')->count())->toBe(1);
    expect($workspace->getFirstMedia('logo')->id)->toBe($media2->id);
    expect(Media::find($media1->id))->toBeNull();
});

test('adding media to multiple collection does not clear existing', function (): void {
    $workspace = Workspace::factory()->create();
    $file1 = UploadedFile::fake()->image('image1.jpg', 100, 100);
    $file2 = UploadedFile::fake()->image('image2.jpg', 100, 100);

    $workspace->addMedia($file1, Media::COLLECTION_UPLOADS);
    $workspace->addMedia($file2, Media::COLLECTION_UPLOADS);

    expect($workspace->getMedia(Media::COLLECTION_UPLOADS)->count())->toBe(2);
});

test('model can add media from file path', function (): void {
    $workspace = Workspace::factory()->create();

    $tempFile = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($tempFile, file_get_contents(__DIR__.'/../../fixtures/1x1.png'));

    $media = $workspace->addMediaFromPath($tempFile, 'uploaded.png', 'logo');

    expect($media)->toBeInstanceOf(Media::class);
    expect($media->original_filename)->toBe('uploaded.png');
    Storage::assertExists($media->path);

    unlink($tempFile);
});

test('model can add video media from file path via stream', function (): void {
    $workspace = Workspace::factory()->create();

    $tempFile = tempnam(sys_get_temp_dir(), 'vid');
    $bytes = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 64);
    file_put_contents($tempFile, $bytes);

    $media = $workspace->addMediaFromPath($tempFile, 'clip.mp4', Media::COLLECTION_UPLOADS);

    expect($media->type->value)->toBe('video');
    expect($media->size)->toBe(strlen($bytes));
    expect($media->mime_type)->toBe('video/mp4');
    Storage::assertExists($media->path);

    unlink($tempFile);
});

test('model can clear media collection', function (): void {
    $workspace = Workspace::factory()->create();
    $file1 = UploadedFile::fake()->image('logo1.jpg', 100, 100);
    $file2 = UploadedFile::fake()->image('logo2.jpg', 100, 100);
    $file3 = UploadedFile::fake()->image('logo3.jpg', 100, 100);

    // Add to 'logo' collection (single, will only keep last one)
    $workspace->addMedia($file1, 'logo');

    // Need to use a 'multiple' collection model
    $ws = Workspace::factory()->create();
    $ws->addMedia($file2, Media::COLLECTION_UPLOADS);
    $ws->addMedia($file3, Media::COLLECTION_UPLOADS);

    expect($ws->getMedia(Media::COLLECTION_UPLOADS)->count())->toBe(2);

    $ws->clearMediaCollection(Media::COLLECTION_UPLOADS);

    expect($ws->getMedia(Media::COLLECTION_UPLOADS)->count())->toBe(0);
});

test('is single media collection returns true for single collections', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->isSingleMediaCollection('logo'))->toBeTrue();
});

test('is single media collection returns false for multiple collections', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->isSingleMediaCollection(Media::COLLECTION_UPLOADS))->toBeFalse();
});

test('is single media collection returns false for undefined collections', function (): void {
    $workspace = Workspace::factory()->create();

    expect($workspace->isSingleMediaCollection('undefined'))->toBeFalse();
});

test('add media detects video type', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->create('video.mp4', 1000, 'video/mp4');

    $media = $workspace->addMedia($file, 'logo');

    expect($media->type->value)->toBe('video');
});

test('add media detects document type for a pdf', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->create('deck.pdf', 1000, 'application/pdf');

    $media = $workspace->addMedia($file, 'logo');

    expect($media->type->value)->toBe('document');
});

test('add media throws on unsupported MIME type', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->create('archive.zip', 1000, 'application/zip');

    expect(fn () => $workspace->addMedia($file, 'logo'))
        ->toThrow(ValidationException::class, __('posts.composer.upload_errors.unsupported_type'));
});

test('add media includes custom meta', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('logo.jpg', 100, 100);

    $media = $workspace->addMedia($file, 'logo', ['custom_key' => 'custom_value']);

    expect($media->meta)->toHaveKey('custom_key');
    expect($media->meta['custom_key'])->toBe('custom_value');
});

test('add media from path detects image dimensions', function (): void {
    $workspace = Workspace::factory()->create();

    // Create a real image file
    $tempFile = tempnam(sys_get_temp_dir(), 'test');
    $image = imagecreatetruecolor(200, 150);
    imagejpeg($image, $tempFile);
    imagedestroy($image);

    $media = $workspace->addMediaFromPath($tempFile, 'test.jpg', 'logo');

    expect($media->meta)->toHaveKey('width');
    expect($media->meta)->toHaveKey('height');
    expect($media->meta['width'])->toBe(200);
    expect($media->meta['height'])->toBe(150);

    unlink($tempFile);
});

test('user has_photo returns false when no media', function (): void {
    $user = User::factory()->create(['name' => 'Test User']);

    expect($user->has_photo)->toBeFalse();
    expect($user->photo_url)->toBeNull();
});

test('user has_photo returns true when avatar exists', function (): void {
    $user = User::factory()->create(['name' => 'Test User']);
    $file = UploadedFile::fake()->image('avatar.jpg', 100, 100);
    $user->addMedia($file, 'avatar');

    $user->refresh();

    expect($user->has_photo)->toBeTrue();
    expect($user->photo_url)->not->toBeNull();
});

test('isVideo detects mp4 files', function (): void {
    $media = new Media(['path' => 'medias/test.mp4']);
    expect($media->isVideo())->toBeTrue();
    expect($media->isImage())->toBeFalse();
});

test('isVideo detects mov files', function (): void {
    $media = new Media(['path' => 'medias/test.mov']);
    expect($media->isVideo())->toBeTrue();
});

test('isImage detects jpg files', function (): void {
    $media = new Media(['path' => 'medias/test.jpg']);
    expect($media->isImage())->toBeTrue();
    expect($media->isVideo())->toBeFalse();
});

test('isImage detects png files', function (): void {
    $media = new Media(['path' => 'medias/test.png']);
    expect($media->isImage())->toBeTrue();
});

test('isVideo returns false for image files', function (): void {
    $media = new Media(['path' => 'medias/test.webp']);
    expect($media->isVideo())->toBeFalse();
    expect($media->isImage())->toBeTrue();
});

test('mp4 with quicktime mime still detected as video by path', function (): void {
    $media = new Media(['path' => 'medias/test.mp4', 'mime_type' => 'video/quicktime']);
    expect($media->isVideo())->toBeTrue();
});

test('PNG upload is converted to JPEG at upload time', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('photo.png', 200, 150);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS);

    expect($media->mime_type)->toBe('image/jpeg')
        ->and($media->path)->toEndWith('.jpg')
        ->and(pathinfo($media->path, PATHINFO_EXTENSION))->toBe('jpg');

    $bytes = Storage::get($media->path);
    expect(substr($bytes, 0, 3))->toBe("\xFF\xD8\xFF"); // JPEG SOI marker
});

test('JPEG upload stays as JPEG (no-op)', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 200, 150);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS);

    expect($media->mime_type)->toBe('image/jpeg')
        ->and(pathinfo($media->path, PATHINFO_EXTENSION))->toBe('jpg');
});

test('GIF upload preserves GIF format for animation', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('anim.gif', 200, 150);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS);

    expect($media->mime_type)->toBe('image/gif')
        ->and(pathinfo($media->path, PATHINFO_EXTENSION))->toBe('gif');
});

test('WebP upload is converted to JPEG', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('photo.webp', 200, 150);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS);

    expect($media->mime_type)->toBe('image/jpeg')
        ->and(pathinfo($media->path, PATHINFO_EXTENSION))->toBe('jpg');
});

test('model can add media from stored path', function (): void {
    $workspace = Workspace::factory()->create();
    $content = file_get_contents(__DIR__.'/../../fixtures/1x1.png');
    Storage::put('medias/existing.png', $content);

    $media = $workspace->addMediaFromStoredPath('medias/existing.png', 'existing.png', 'image/png', strlen($content), Media::COLLECTION_UPLOADS);

    expect($media)->toBeInstanceOf(Media::class);
    expect($media->original_filename)->toBe('existing.png');
    expect($media->path)->toBe('medias/existing.png');
    expect($media->mime_type)->toBe('image/png');
    expect($media->size)->toBe(strlen($content));
});

test('add media from stored path sanitizes invalid UTF-8 bytes in the original filename', function (): void {
    $workspace = Workspace::factory()->create();
    $content = file_get_contents(__DIR__.'/../../fixtures/1x1.png');
    Storage::put('medias/existing.png', $content);
    $invalidName = "earnings \x97 report.png";

    $media = $workspace->addMediaFromStoredPath('medias/existing.png', $invalidName, 'image/png', strlen($content), Media::COLLECTION_UPLOADS);

    expect(mb_check_encoding($media->original_filename, 'UTF-8'))->toBeTrue();
    expect($media->original_filename)->toBe('earnings ? report.png');
});

test('add media sanitizes invalid UTF-8 bytes in the original filename', function (): void {
    $workspace = Workspace::factory()->create();
    $invalidName = "earnings \x97 report.jpg";
    $file = UploadedFile::fake()->image($invalidName, 100, 100);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS);

    expect(mb_check_encoding($media->original_filename, 'UTF-8'))->toBeTrue();
    expect($media->original_filename)->toBe('earnings ? report.jpg');
});

test('add media from path sanitizes invalid UTF-8 bytes in the original filename', function (): void {
    $workspace = Workspace::factory()->create();
    $tempFile = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($tempFile, file_get_contents(__DIR__.'/../../fixtures/1x1.png'));
    $invalidName = "earnings \x97 report.png";

    $media = $workspace->addMediaFromPath($tempFile, $invalidName, Media::COLLECTION_UPLOADS);

    expect(mb_check_encoding($media->original_filename, 'UTF-8'))->toBeTrue();
    expect($media->original_filename)->toBe('earnings ? report.png');

    unlink($tempFile);
});

test('client meta is merged into media meta', function (): void {
    $workspace = Workspace::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg', 640, 480);

    $media = $workspace->addMedia($file, Media::COLLECTION_UPLOADS, ['duration' => 12.5]);

    expect($media->meta)->toHaveKey('duration', 12.5)
        ->and($media->meta)->toHaveKey('width')
        ->and($media->meta)->toHaveKey('height');
});

test('user avatar accessors ignore an unrelated media load and use the avatar relation', function (): void {
    $user = User::factory()->create();
    Media::factory()->create([
        'mediable_type' => $user->getMorphClass(),
        'mediable_id' => $user->id,
        'collection' => 'avatar',
        'path' => 'avatars/me.jpg',
    ]);

    $withoutAvatar = User::query()->with(['media' => fn ($media) => $media->where('collection', 'default')])->findOrFail($user->id);
    $withAvatar = User::query()->with('avatarMedia')->findOrFail($user->id);
    $withoutRelation = User::query()->findOrFail($user->id);

    expect($withoutAvatar->relationLoaded('media'))->toBeTrue()
        ->and($withoutAvatar->media)->toBeEmpty()
        ->and($withoutAvatar->has_photo)->toBeTrue()
        ->and($withoutAvatar->photo_url)->toBe(Storage::url('avatars/me.jpg'))
        ->and($withAvatar->has_photo)->toBeTrue()
        ->and($withAvatar->photo_url)->toBe(Storage::url('avatars/me.jpg'))
        ->and($withoutRelation->has_photo)->toBeTrue();
});

test('user avatar accessors report no photo when none exists', function (): void {
    $user = User::query()->with('avatarMedia')->findOrFail(User::factory()->create()->id);

    expect($user->relationLoaded('avatarMedia'))->toBeTrue()
        ->and($user->has_photo)->toBeFalse()
        ->and($user->photo_url)->toBeNull();
});
