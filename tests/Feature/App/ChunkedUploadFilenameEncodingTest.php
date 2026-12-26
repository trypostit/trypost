<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Media;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Storage::fake();

    $this->account = Account::factory()->create();
    $this->user = User::factory()->create([
        'account_id' => $this->account->id,
    ]);
    $this->account->update(['owner_id' => $this->user->id]);
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->user->id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_test_'.fake()->uuid(),
        'stripe_status' => 'active',
        'stripe_price' => 'price_123',
    ]);
});

function postEncodedChunkedUpload(string $fileName, string $content): TestResponse
{
    $size = strlen($content);

    return test()->actingAs(test()->user)->call(
        'POST',
        route('app.media.store-chunked'),
        [], [], [],
        [
            'HTTP_CONTENT_RANGE' => 'bytes 0-'.($size - 1).'/'.$size,
            'HTTP_X_FILE_NAME' => rawurlencode($fileName),
            'HTTP_X_UPLOAD_ID' => Str::uuid()->toString(),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/octet-stream',
        ],
        $content,
    );
}

test('chunked upload accepts filename with en-dash when percent-encoded', function (): void {
    $fileName = 'Corte 6 – Quantidade ou qualidade_ Os dois..png';
    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));

    $response = postEncodedChunkedUpload($fileName, $content);

    $response->assertSuccessful();
    $response->assertJson(['done' => true]);
    expect($this->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->original_filename)
        ->toBe(strtolower($fileName));
});

test('chunked upload accepts filename with emoji when percent-encoded', function (): void {
    $fileName = 'launch-🚀-photo.png';
    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));

    $response = postEncodedChunkedUpload($fileName, $content);

    $response->assertSuccessful();
    expect($this->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->original_filename)
        ->toBe(strtolower($fileName));
});

test('chunked upload accepts filename with spaces and double-dot extension', function (): void {
    $fileName = 'my video file..png';
    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));

    $response = postEncodedChunkedUpload($fileName, $content);

    $response->assertSuccessful();
    expect($this->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->original_filename)
        ->toBe('my video file..png');
});

test('chunked upload still accepts plain ascii filename without encoding', function (): void {
    $content = file_get_contents(base_path('tests/fixtures/1x1.png'));
    $size = strlen($content);

    $response = $this->actingAs($this->user)->call(
        'POST',
        route('app.media.store-chunked'),
        [], [], [],
        [
            'HTTP_CONTENT_RANGE' => 'bytes 0-'.($size - 1).'/'.$size,
            'HTTP_X_FILE_NAME' => 'plain-ascii.png',
            'HTTP_X_UPLOAD_ID' => Str::uuid()->toString(),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/octet-stream',
        ],
        $content,
    );

    $response->assertSuccessful();
    expect($this->workspace->getMedia(Media::COLLECTION_UPLOADS)->first()->original_filename)
        ->toBe('plain-ascii.png');
});

test('chunked upload rejects unsupported extension even when percent-encoded', function (): void {
    $response = postEncodedChunkedUpload('malware – payload.exe', str_repeat('x', 100));

    $response->assertUnprocessable();
});

test('chunked upload streams a video file to storage on finalize', function (): void {
    // Minimal ISO BMFF ("ftyp") so mime_content_type reports video/mp4.
    $content = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 64);
    $fileName = 'Quantidade ou Qualidade_ Os dois..mp4';

    $response = postEncodedChunkedUpload($fileName, $content);

    $response->assertSuccessful();
    $response->assertJson(['done' => true, 'type' => 'video']);

    $media = $this->workspace->getMedia(Media::COLLECTION_UPLOADS)->first();
    expect($media->original_filename)->toBe(strtolower($fileName));
    expect($media->type->value)->toBe('video');
    expect($media->size)->toBe(strlen($content));
    Storage::assertExists($media->path);
});
