<?php

declare(strict_types=1);

use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\AttachMediaFromUploadTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake();
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->post = Post::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]);

    $this->token = (string) Str::uuid();
    $this->media = Media::factory()->stored()->create([
        'mediable_type' => (new Workspace)->getMorphClass(),
        'mediable_id' => $this->workspace->id,
        'collection' => 'uploads',
        'upload_token' => $this->token,
    ]);
});

test('attaches the uploaded Media to the post', function (): void {
    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => $this->token,
        ]);

    $response->assertOk();
    expect($this->post->fresh()->media)->toHaveCount(1);
});

test('attaches an uploaded Media with alt text stored in meta', function (): void {
    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => $this->token,
            'alt' => 'A scenic mountain view',
        ]);

    $response->assertOk();
    expect(data_get($this->post->fresh()->media, '0.meta.alt_text'))->toBe('A scenic mountain view');
});

test('stores alt text on a video upload', function (): void {
    $video = Media::factory()->stored()->video()->create([
        'mediable_type' => (new Workspace)->getMorphClass(),
        'mediable_id' => $this->workspace->id,
        'collection' => 'uploads',
        'upload_token' => (string) Str::uuid(),
    ]);

    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => $video->upload_token,
            'alt' => 'a cyclist crossing a bridge',
        ]);

    $response->assertOk();

    expect(data_get($this->post->fresh()->media, '0.type'))->toBe('video')
        ->and(data_get($this->post->fresh()->media, '0.meta.alt_text'))->toBe('a cyclist crossing a bridge');
});

test('rejects alt text over the max length', function (): void {
    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => $this->token,
            'alt' => str_repeat('a', 2001),
        ]);

    $response->assertHasErrors();
});

test('rejects a token from a different workspace', function (): void {
    $other = User::factory()->create();
    $otherWs = Workspace::factory()->create(['user_id' => $other->id]);

    $foreignToken = (string) Str::uuid();
    Media::factory()->stored()->create([
        'mediable_type' => (new Workspace)->getMorphClass(),
        'mediable_id' => $otherWs->id,
        'collection' => 'uploads',
        'upload_token' => $foreignToken,
    ]);

    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => $foreignToken,
        ]);

    $response->assertHasErrors();
    expect($this->post->fresh()->media)->toHaveCount(0);
});

test('rejects an unknown upload_token', function (): void {
    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $this->post->id,
            'upload_token' => (string) Str::uuid(),
        ]);

    $response->assertHasErrors();
});

test('rejects a post from another workspace', function (): void {
    $other = User::factory()->create();
    $otherWs = Workspace::factory()->create(['user_id' => $other->id]);
    $otherPost = Post::factory()->create([
        'workspace_id' => $otherWs->id,
        'user_id' => $other->id,
    ]);

    $response = TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, [
            'post_id' => $otherPost->id,
            'upload_token' => $this->token,
        ]);

    $response->assertHasErrors();
});
