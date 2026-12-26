<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

test('inertia shares content type media rules for the frontend', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.posts.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('contentTypeMediaRules')
            ->where('contentTypeMediaRules.instagram_reel.max_video_duration_sec', 900)
            ->where('contentTypeMediaRules.instagram_reel.max_video_bytes', 300 * 1024 * 1024)
            ->where('contentTypeMediaRules.instagram_reel.accept_images', false)
            ->where('contentTypeMediaRules.instagram_feed.requires_media', true)
            ->where('contentTypeMediaRules.discord_message.accepts_gif', true)
            ->where('contentTypeMediaRules.bluesky_post.accepts_mov', true)
            ->where('contentTypeMediaRules.facebook_reel.max_video_duration_sec', 90)
            ->where('contentTypeMediaRules.tiktok_video.max_video_duration_sec', 10 * 60)
            ->where('contentTypeMediaRules.linkedin_post.max_document_bytes', 100 * 1024 * 1024)
            ->where('contentTypeMediaRules.instagram_feed.crop_presets', ['3:4', '4:5', '1:1', '1.91:1'])
            ->where('contentTypeMediaRules.instagram_feed.supports_user_tags', true)
            ->where('contentTypeMediaRules.tiktok_photo.supports_alt_text', false)
            ->where('defaultCropPresets', ['1:1', '9:16'])
        );
});
