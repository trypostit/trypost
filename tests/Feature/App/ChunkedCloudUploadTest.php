<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Media;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Media\ChunkedAssetReceiver;
use App\Services\Media\ChunkedCloudUploader;
use Aws\Result;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Cache::flush();
});

function seedChunkedUploadWorkspace(): void
{
    test()->account = Account::factory()->create();
    test()->user = User::factory()->create(['account_id' => test()->account->id]);
    test()->account->update(['owner_id' => test()->user->id]);
    test()->workspace = Workspace::factory()->create([
        'account_id' => test()->account->id,
        'user_id' => test()->user->id,
    ]);
    test()->workspace->members()->attach(test()->user->id, membershipPivot('member'));
    test()->user->update(['current_workspace_id' => test()->workspace->id]);
    test()->account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_test_'.fake()->uuid(),
        'stripe_status' => 'active',
        'stripe_price' => 'price_123',
    ]);
}

function fakeMp4Bytes(): string
{
    return "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 64);
}

function postChunkedAsset(string $fileName, string $content, int $rangeStart = 0, ?int $totalSize = null, ?string $uploadId = null, ?string $duration = null): TestResponse
{
    $totalSize ??= strlen($content);
    $rangeEnd = $rangeStart + strlen($content) - 1;

    $headers = [
        'HTTP_CONTENT_RANGE' => "bytes {$rangeStart}-{$rangeEnd}/{$totalSize}",
        'HTTP_X_FILE_NAME' => rawurlencode($fileName),
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/octet-stream',
    ];

    if ($uploadId !== null) {
        $headers['HTTP_X_UPLOAD_ID'] = $uploadId;
    }

    if ($duration !== null) {
        $headers['HTTP_X_MEDIA_DURATION'] = $duration;
    }

    return test()->actingAs(test()->user)->call(
        'POST',
        route('app.media.store-chunked'),
        [], [], [],
        $headers,
        $content,
    );
}

// ─── Strategy selection (all disks × file types) ─────────────────

test('shouldUseMultipart is only true for object-storage disks with video or pdf', function (string $disk, string $driver, string $fileName, bool $expected): void {
    config([
        "filesystems.disks.{$disk}.driver" => $driver,
        'filesystems.default' => $disk,
    ]);

    $uploader = new ChunkedCloudUploader(Cache::store(), disk: $disk);

    expect($uploader->shouldUseMultipart($fileName))->toBe($expected);
    expect($uploader->isObjectStorageDisk($disk))->toBe($driver === 's3');
})->with([
    'local video' => ['local', 'local', 'clip.mp4', false],
    'local pdf' => ['local', 'local', 'deck.pdf', false],
    'local image' => ['local', 'local', 'photo.png', false],
    'public video' => ['public', 'local', 'clip.mp4', false],
    'public pdf' => ['public', 'local', 'deck.pdf', false],
    'public image' => ['public', 'local', 'photo.png', false],
    's3 video' => ['s3', 's3', 'clip.mp4', true],
    's3 pdf' => ['s3', 's3', 'deck.pdf', true],
    's3 image' => ['s3', 's3', 'photo.png', false],
    'r2 video' => ['r2', 's3', 'clip.mp4', true],
    'r2 pdf' => ['r2', 's3', 'deck.pdf', true],
    'r2 image' => ['r2', 's3', 'photo.png', false],
    'spaces video' => ['spaces', 's3', 'clip.mp4', true],
    'spaces pdf' => ['spaces', 's3', 'deck.pdf', true],
    'spaces image' => ['spaces', 's3', 'photo.png', false],
]);

// ─── Multipart mechanics (object storage) ────────────────────────

test('chunked cloud uploader uploads parts and completes multipart', function (): void {
    $client = Mockery::mock(S3Client::class);

    $client->shouldReceive('createMultipartUpload')
        ->once()
        ->andReturn(new Result(['UploadId' => 'upload-1']));

    $client->shouldReceive('uploadPart')
        ->twice()
        ->andReturn(new Result(['ETag' => '"etag-a"']), new Result(['ETag' => '"etag-b"']));

    $client->shouldReceive('completeMultipartUpload')
        ->once()
        ->withArgs(function (array $args) {
            expect(data_get($args, 'UploadId'))->toBe('upload-1');
            expect(data_get($args, 'MultipartUpload.Parts'))->toHaveCount(2);

            return true;
        })
        ->andReturn(new Result([]));

    $uploader = new ChunkedCloudUploader(Cache::store(), $client, 'test-bucket', 'r2');
    $chunk1 = str_repeat('a', ChunkedCloudUploader::MIN_PART_BYTES);
    $chunk2 = str_repeat('b', 50);
    $total = strlen($chunk1) + strlen($chunk2);

    $mid = $uploader->receiveChunk('id-1', 'video.mp4', $chunk1, 0, strlen($chunk1) - 1, $total);
    expect($mid)->toMatchArray(['done' => false]);

    $done = $uploader->receiveChunk(
        'id-1',
        'video.mp4',
        $chunk2,
        strlen($chunk1),
        $total - 1,
        $total,
    );

    expect($done['done'])->toBeTrue();
    expect($done['size'])->toBe($total);
    expect($done['path'])->toStartWith('medias/');
    expect($done['path'])->toEndWith('.mp4');
    expect(Cache::get('chunked-cloud-upload:id-1'))->toBeNull();
});

test('chunked cloud uploader reads a byte range from the stored object', function (): void {
    $client = Mockery::mock(S3Client::class);
    $client->shouldReceive('getObject')
        ->once()
        ->with(['Bucket' => 'test-bucket', 'Key' => 'medias/clip.mp4', 'Range' => 'bytes=40-55'])
        ->andReturn(new Result(['Body' => 'sixteen bytes!!!']));

    $uploader = new ChunkedCloudUploader(Cache::store(), $client, 'test-bucket', 'r2');

    expect($uploader->readRange('medias/clip.mp4', 40, 16))->toBe('sixteen bytes!!!');
});

test('chunked cloud uploader rejects undersized non-final parts', function (): void {
    $uploader = new ChunkedCloudUploader(
        Cache::store(),
        Mockery::mock(S3Client::class),
        'test-bucket',
        'r2',
    );

    expect(fn () => $uploader->receiveChunk(
        'id-small',
        'video.mp4',
        str_repeat('a', 100),
        0,
        99,
        ChunkedCloudUploader::MIN_PART_BYTES + 200,
    ))->toThrow(InvalidArgumentException::class);
});

test('chunked cloud uploader rejects unexpected offsets', function (): void {
    $client = Mockery::mock(S3Client::class);
    $client->shouldReceive('createMultipartUpload')
        ->once()
        ->andReturn(new Result(['UploadId' => 'upload-1']));
    $client->shouldReceive('uploadPart')
        ->once()
        ->andReturn(new Result(['ETag' => '"etag-a"']));

    $uploader = new ChunkedCloudUploader(Cache::store(), $client, 'test-bucket', 'r2');
    $chunk1 = str_repeat('a', ChunkedCloudUploader::MIN_PART_BYTES);
    $total = ChunkedCloudUploader::MIN_PART_BYTES * 2;

    $uploader->receiveChunk('id-gap', 'video.mp4', $chunk1, 0, strlen($chunk1) - 1, $total);

    expect(fn () => $uploader->receiveChunk(
        'id-gap',
        'video.mp4',
        $chunk1,
        ChunkedCloudUploader::MIN_PART_BYTES + 10,
        ChunkedCloudUploader::MIN_PART_BYTES * 2 + 9,
        $total,
    ))->toThrow(InvalidArgumentException::class);
});

test('chunked cloud uploader is idempotent when a chunk is retried', function (): void {
    $client = Mockery::mock(S3Client::class);
    $client->shouldReceive('createMultipartUpload')
        ->once()
        ->andReturn(new Result(['UploadId' => 'upload-1']));
    $client->shouldReceive('uploadPart')
        ->once()
        ->andReturn(new Result(['ETag' => '"etag-a"']));

    $uploader = new ChunkedCloudUploader(Cache::store(), $client, 'test-bucket', 'r2');
    $chunk1 = str_repeat('a', ChunkedCloudUploader::MIN_PART_BYTES);
    $total = ChunkedCloudUploader::MIN_PART_BYTES + 50;

    $first = $uploader->receiveChunk('id-retry', 'video.mp4', $chunk1, 0, strlen($chunk1) - 1, $total);
    $retry = $uploader->receiveChunk('id-retry', 'video.mp4', $chunk1, 0, strlen($chunk1) - 1, $total);

    expect($first)->toMatchArray(['done' => false]);
    expect($retry)->toMatchArray(['done' => false, 'progress' => $first['progress']]);
});

// ─── Per-attempt identifier (concurrent duplicate uploads) ───────

test('receive derives a distinct identifier per upload attempt', function (): void {
    seedChunkedUploadWorkspace();

    $seen = [];
    $cloud = Mockery::mock(ChunkedCloudUploader::class);
    $cloud->shouldReceive('shouldUseMultipart')->andReturn(true);
    $cloud->shouldReceive('receiveChunk')
        ->twice()
        ->withArgs(function (string $identifier) use (&$seen) {
            $seen[] = $identifier;

            return true;
        })
        ->andReturn(['done' => false, 'progress' => 10]);

    $receiver = new ChunkedAssetReceiver($cloud);
    $receiver->receive(test()->workspace, test()->user, 'video.mp4', 'chunk', 0, 99, 1000, 'attempt-a');
    $receiver->receive(test()->workspace, test()->user, 'video.mp4', 'chunk', 0, 99, 1000, 'attempt-b');

    expect($seen[0])->not->toBe($seen[1]);
});

// ─── HTTP: local / public assemble path ──────────────────────────

test('chunked upload stores video on the local disk via assemble path', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $content = fakeMp4Bytes();
    $response = postChunkedAsset('clip.mp4', $content, uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'video']);

    $media = test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first();
    expect($media->original_filename)->toBe('clip.mp4');
    expect($media->size)->toBe(strlen($content));
    Storage::disk('local')->assertExists($media->path);
});

test('chunked upload stores video on the public disk via assemble path', function (): void {
    config(['filesystems.default' => 'public']);
    Storage::fake('public');
    seedChunkedUploadWorkspace();

    $content = fakeMp4Bytes();
    $response = postChunkedAsset('clip.mp4', $content, uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'video']);

    $media = test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first();
    expect($media->type->value)->toBe('video');
    Storage::disk('public')->assertExists($media->path);
});

test('chunked upload on local disk reports progress across multiple chunks', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $part1 = fakeMp4Bytes();
    $part2 = str_repeat("\0", 50);
    $total = strlen($part1) + strlen($part2);
    $uploadId = Str::uuid()->toString();

    $mid = postChunkedAsset('clip.mp4', $part1, 0, $total, uploadId: $uploadId);
    $mid->assertSuccessful();
    $mid->assertJson(['done' => false]);
    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->count())->toBe(0);

    $done = postChunkedAsset('clip.mp4', $part2, strlen($part1), $total, uploadId: $uploadId);
    $done->assertSuccessful();
    $done->assertJson(['done' => true, 'type' => 'video']);
    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->count())->toBe(1);
});

test('chunked upload stores image on local disk', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));
    $response = postChunkedAsset('photo.png', $content, uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'image']);
    Storage::disk('local')->assertExists(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->path);
});

test('chunked upload reads the duration and size from the assembled file and ignores the browser duration', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    postChunkedAsset('clip.mp4', file_get_contents(base_path('tests/fixtures/sample.mp4')), uploadId: Str::uuid()->toString(), duration: '61.437')
        ->assertSuccessful()
        ->assertJsonPath('meta.width', 64)
        ->assertJsonPath('meta.height', 64);

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta)->toEqual(['duration' => 1.0, 'width' => 64, 'height' => 64]);
});

test('chunked upload falls back to the browser duration when the file carries none', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: '61.437')->assertSuccessful();

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta)->toEqual(['duration' => 61.44]);
});

test('chunked upload probes the duration and size from object storage on the multipart path', function (): void {
    config(['filesystems.default' => 's3', 'filesystems.disks.s3.driver' => 's3']);
    Storage::fake('s3');
    seedChunkedUploadWorkspace();

    $bytes = file_get_contents(base_path('tests/fixtures/sample.mp4'));

    $fake = Mockery::mock(ChunkedCloudUploader::class);
    $fake->shouldReceive('shouldUseMultipart')->with('clip.mp4')->andReturn(true);
    $fake->shouldReceive('receiveChunk')->once()->andReturn([
        'done' => true, 'progress' => 100, 'path' => 'medias/clip.mp4', 'size' => strlen($bytes), 'mime_type' => 'video/mp4',
    ]);
    $fake->shouldReceive('readRange')
        ->with('medias/clip.mp4', Mockery::type('int'), Mockery::type('int'))
        ->andReturnUsing(fn (string $key, int $offset, int $length) => substr($bytes, $offset, $length));
    app()->instance(ChunkedCloudUploader::class, $fake);

    postChunkedAsset('clip.mp4', 'fake-video!!', uploadId: Str::uuid()->toString(), duration: '600')->assertSuccessful();

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta)->toEqual(['duration' => 1.0, 'width' => 64, 'height' => 64]);
});

test('chunked upload never probes object storage for a non-video on the multipart path', function (): void {
    config(['filesystems.default' => 's3', 'filesystems.disks.s3.driver' => 's3']);
    Storage::fake('s3');
    seedChunkedUploadWorkspace();

    $fake = Mockery::mock(ChunkedCloudUploader::class);
    $fake->shouldReceive('shouldUseMultipart')->with('deck.pdf')->andReturn(true);
    $fake->shouldReceive('receiveChunk')->once()->andReturn([
        'done' => true, 'progress' => 100, 'path' => 'medias/deck.pdf', 'size' => 12, 'mime_type' => 'application/pdf',
    ]);
    $fake->shouldNotReceive('readRange');
    app()->instance(ChunkedCloudUploader::class, $fake);

    postChunkedAsset('deck.pdf', '%PDF-1.4 xx', uploadId: Str::uuid()->toString(), duration: '600')->assertSuccessful();

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta ?? [])->not->toHaveKey('duration');
});

test('chunked upload stores no duration when the browser reports zero and the file carries none', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: '0')->assertSuccessful();

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta ?? [])->not->toHaveKey('duration');
});

test('chunked upload keeps the browser duration when object storage cannot be probed', function (): void {
    config(['filesystems.default' => 's3', 'filesystems.disks.s3.driver' => 's3']);
    Storage::fake('s3');
    seedChunkedUploadWorkspace();

    $fake = Mockery::mock(ChunkedCloudUploader::class);
    $fake->shouldReceive('shouldUseMultipart')->with('clip.mp4')->andReturn(true);
    $fake->shouldReceive('receiveChunk')->once()->andReturn([
        'done' => true, 'progress' => 100, 'path' => 'medias/clip.mp4', 'size' => 12, 'mime_type' => 'video/mp4',
    ]);
    $fake->shouldReceive('readRange')->andThrow(new RuntimeException('range GET failed'));
    app()->instance(ChunkedCloudUploader::class, $fake);

    postChunkedAsset('clip.mp4', 'fake-video!!', uploadId: Str::uuid()->toString(), duration: '600')->assertSuccessful();

    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->meta)->toEqual(['duration' => 600.0]);
});

test('chunked upload ignores the duration header on images and without it stores no duration', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    postChunkedAsset('photo.png', file_get_contents(base_path('tests/fixtures/1x1.png')), uploadId: Str::uuid()->toString(), duration: '12')->assertSuccessful();
    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString())->assertSuccessful();

    $byName = test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->get()->keyBy('original_filename');
    expect($byName['photo.png']->meta)->not->toHaveKey('duration');
    expect($byName['clip.mp4']->meta ?? [])->not->toHaveKey('duration');
});

test('chunked upload rejects a non-numeric, negative or absurd duration header', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: 'abc')->assertUnprocessable();
    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: '-1')->assertUnprocessable();
    // `numeric` accepts `1e999`, which casts to INF and cannot be JSON-encoded into the meta column.
    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: '1e999')->assertUnprocessable();
    postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString(), duration: '86401')->assertUnprocessable();
});

// ─── HTTP: object storage ────────────────────────────────────────

test('chunked upload uses multipart for videos on s3 disks', function (string $disk): void {
    config([
        'filesystems.default' => $disk,
        "filesystems.disks.{$disk}.driver" => 's3',
    ]);
    Storage::fake($disk);
    seedChunkedUploadWorkspace();

    $fake = Mockery::mock(ChunkedCloudUploader::class);
    $fake->shouldReceive('shouldUseMultipart')->with('clip.mp4')->andReturn(true);
    $fake->shouldReceive('receiveChunk')
        ->once()
        ->andReturn([
            'done' => true,
            'progress' => 100,
            'path' => "medias/{$disk}-clip.mp4",
            'size' => 12,
            'mime_type' => 'video/mp4',
        ]);
    app()->instance(ChunkedCloudUploader::class, $fake);

    $response = postChunkedAsset('clip.mp4', 'fake-video!!', uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson([
        'done' => true,
        'path' => "medias/{$disk}-clip.mp4",
        'type' => 'video',
    ]);
    expect(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->path)->toBe("medias/{$disk}-clip.mp4");
})->with(['s3', 'r2', 'spaces']);

test('chunked upload on s3 still assembles images without multipart', function (): void {
    config([
        'filesystems.default' => 's3',
        'filesystems.disks.s3.driver' => 's3',
    ]);
    Storage::fake('s3');
    seedChunkedUploadWorkspace();

    $mock = Mockery::mock(ChunkedCloudUploader::class);
    $mock->shouldReceive('shouldUseMultipart')->with('photo.png')->andReturn(false);
    $mock->shouldNotReceive('receiveChunk');
    app()->instance(ChunkedCloudUploader::class, $mock);

    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));
    $response = postChunkedAsset('photo.png', $content, uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'image']);
    Storage::disk('s3')->assertExists(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->path);
});

test('chunked upload on local never calls multipart receiveChunk for videos', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $mock = Mockery::mock(ChunkedCloudUploader::class);
    $mock->shouldReceive('shouldUseMultipart')->with('clip.mp4')->andReturn(false);
    $mock->shouldNotReceive('receiveChunk');
    app()->instance(ChunkedCloudUploader::class, $mock);

    $response = postChunkedAsset('clip.mp4', fakeMp4Bytes(), uploadId: Str::uuid()->toString());

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'video']);
    Storage::disk('local')->assertExists(test()->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->path);
});

test('chunked upload rejects a request with no X-Upload-Id header', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $response = postChunkedAsset('clip.mp4', fakeMp4Bytes());

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('upload_id');
});

// ─── Concurrent duplicate uploads (regression for Nightwatch #23) ─
//
// Same user, same filename, same total size, in flight at the same time —
// e.g. the media picker dialog is closed mid-upload and reopened, then the
// same file is uploaded again. Pre-fix these two attempts shared a single
// server-side identifier and stepped on each other's state.

test('a second attempt completing does not corrupt or crash an in-flight sibling attempt on the multipart cloud path', function (): void {
    config(['filesystems.default' => 'r2', 'filesystems.disks.r2.driver' => 's3']);
    Storage::fake('r2');
    seedChunkedUploadWorkspace();

    $client = Mockery::mock(S3Client::class);
    $client->shouldReceive('createMultipartUpload')
        ->twice()
        ->andReturn(new Result(['UploadId' => 'upload-a']), new Result(['UploadId' => 'upload-b']));
    $client->shouldReceive('uploadPart')
        ->times(4)
        ->andReturn(
            new Result(['ETag' => '"etag-a1"']),
            new Result(['ETag' => '"etag-b1"']),
            new Result(['ETag' => '"etag-b2"']),
            new Result(['ETag' => '"etag-a2"']),
        );
    $client->shouldReceive('completeMultipartUpload')
        ->twice()
        ->andReturn(new Result([]));

    app()->instance(
        ChunkedCloudUploader::class,
        new ChunkedCloudUploader(Cache::store(), $client, 'test-bucket', 'r2'),
    );

    $total = ChunkedCloudUploader::MIN_PART_BYTES + 50;
    $attemptA = Str::uuid()->toString();
    $attemptB = Str::uuid()->toString();

    // Real mp4 magic bytes padded with nulls, so finfo reliably detects
    // video/mp4 on the first chunk regardless of libmagic's signature
    // database — random/arbitrary byte patterns occasionally collide with
    // an unrelated magic number (MZ/PE, SIMH tape, ...) and flake.
    $firstPartA = str_pad(fakeMp4Bytes(), ChunkedCloudUploader::MIN_PART_BYTES, "\0");
    $firstPartB = str_pad(fakeMp4Bytes(), ChunkedCloudUploader::MIN_PART_BYTES, "\0");

    // A0: attempt A starts, first (non-final) part.
    postChunkedAsset('clip.mp4', $firstPartA, 0, $total, uploadId: $attemptA)
        ->assertSuccessful();

    // B0: attempt B, identical filename+size, first part. Pre-fix this shares
    // A's cache key; since A's next_offset is already > 0 it becomes a no-op
    // idempotent replay that silently reuses A's session instead of starting
    // its own.
    postChunkedAsset('clip.mp4', $firstPartB, 0, $total, uploadId: $attemptB)
        ->assertSuccessful();

    // B1: attempt B's final chunk. Pre-fix this matches A's next_offset
    // exactly, so it completes A's own multipart upload using B's bytes as
    // part 2 (silent corruption), then forgets the shared cache key.
    $doneB = postChunkedAsset('clip.mp4', str_repeat('b', 50), ChunkedCloudUploader::MIN_PART_BYTES, $total, uploadId: $attemptB);

    // A1: attempt A's own final chunk. Pre-fix the cache key is now gone, so
    // this throws RuntimeException("Chunked cloud upload session expired or
    // missing.") — the exact Nightwatch #23 crash.
    $doneA = postChunkedAsset('clip.mp4', str_repeat('a', 50), ChunkedCloudUploader::MIN_PART_BYTES, $total, uploadId: $attemptA);

    $doneA->assertSuccessful();
    $doneA->assertJson(['done' => true]);
    $doneB->assertSuccessful();
    $doneB->assertJson(['done' => true]);

    expect($doneA->json('id'))->not->toBe($doneB->json('id'));
    expect($doneA->json('path'))->not->toBe($doneB->json('path'));
});

test('two concurrent attempts of the same file do not corrupt each other on the local assemble path', function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
    seedChunkedUploadWorkspace();

    $header = fakeMp4Bytes();
    $tailA = 'AAAA';
    $tailB = 'BBBB';
    $total = strlen($header) + 4;
    $attemptA = Str::uuid()->toString();
    $attemptB = Str::uuid()->toString();

    postChunkedAsset('clip.mp4', $header, 0, $total, uploadId: $attemptA)->assertSuccessful();
    postChunkedAsset('clip.mp4', $header, 0, $total, uploadId: $attemptB)->assertSuccessful();

    $doneA = postChunkedAsset('clip.mp4', $tailA, strlen($header), $total, uploadId: $attemptA);
    $doneB = postChunkedAsset('clip.mp4', $tailB, strlen($header), $total, uploadId: $attemptB);

    $doneA->assertSuccessful();
    $doneA->assertJson(['done' => true]);
    $doneB->assertSuccessful();
    $doneB->assertJson(['done' => true]);

    $mediaA = Media::find($doneA->json('id'));
    $mediaB = Media::find($doneB->json('id'));

    expect(Storage::disk('local')->get($mediaA->path))->toBe($header.$tailA);
    expect(Storage::disk('local')->get($mediaB->path))->toBe($header.$tailB);
});
