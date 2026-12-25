<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\GoogleBusiness\TopicType;
use App\Enums\Mastodon\Visibility;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\TikTok\PrivacyLevel;
use App\Jobs\PublishPost;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\WorkspaceLabel;
use App\Support\Social\XPoll;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('youtube description survives create read update omission and clear', function (string $description) {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Short title',
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['description' => $description],
    ])->assertCreated();
    $post = Post::findOrFail($response->json('id'));

    expect($post->social_account_id)->toBe($account->id)
        ->and($post->meta)->toEqual(['description' => $description]);
    $this->withHeaders($this->headers)->getJson(route('api.posts.show', $post))
        ->assertOk()
        ->assertJsonPath('meta.description', $description);
    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Draft->value,
        'meta' => ['description' => str_repeat('é', 2501)],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.description');
    expect(data_get($post->fresh()->meta, 'description'))->toBe($description);
    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Draft->value,
        'meta' => [],
    ])->assertOk();
    expect(data_get($post->fresh()->meta, 'description'))->toBe($description);
    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Draft->value,
        'meta' => ['description' => null],
    ])->assertOk();
    expect(data_get($post->fresh()->meta, 'description'))->toBeNull();
})->with([
    'multiline description' => ["Full description\nhttps://example.com\n#video"],
    'programming text' => ["if (a < b && c > d) {}\n<p>Text about HTML</p>"],
    'multibyte byte limit' => [str_repeat('é', 2500)],
]);

it('youtube description rejects invalid API create input', function (string $description) {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Short title',
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['description' => $description],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.description');
})->with([
    'multibyte overflow' => [str_repeat('é', 2501)],
    'ascii overflow' => [str_repeat('a', 5001)],
    'emoji overflow' => [str_repeat('😀', 1251)],
]);

it('youtube description checks effective API metadata before scheduling or publishing', function (string $patch, bool $allowed, string $status) {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account)->create([
        'user_id' => $this->user->id,
        'content' => 'Short title',
        'status' => PostStatus::Draft,
        'media' => [[
            'id' => 'video-1',
            'type' => 'video',
            'path' => 'medias/video.mp4',
            'url' => 'https://example.com/video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'video.mp4',
        ]],
        'meta' => ['description' => str_repeat('a', 5001)],
    ]);
    $data = [
        'status' => $status,
        'scheduled_at' => now()->addHour()->toIso8601String(),
    ];

    if ($patch !== 'omit') {
        $data['meta'] = $patch === 'row' ? [] : ['description' => $patch === 'clear' ? null : 'Valid description'];
    }
    Queue::fake();
    $response = $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), $data);

    if ($allowed) {
        $response->assertOk();
        expect($post->fresh()->status->value)->toBe($status);

        if ($status === PostStatus::Publishing->value) {
            Queue::assertPushed(PublishPost::class);
        }
    } else {
        $response->assertUnprocessable();
        expect(array_keys($response->json('errors')))->toBe(['meta.description']);
        expect($post->fresh()->status)->toBe(PostStatus::Draft);
        Queue::assertNotPushed(PublishPost::class);
    }
})->with([
    'stored invalid description' => ['omit', false],
    'retained invalid description' => ['row', false],
    'replaced description' => ['replace', true],
    'cleared description' => ['clear', true],
])->with([PostStatus::Scheduled->value, PostStatus::Publishing->value]);

beforeEach(function () {
    Storage::fake();
    $result = createApiTestToken();
    $this->user = $result['user'];
    $this->workspace = $result['workspace'];
    $this->plainToken = $result['plain_token'];

    $this->headers = ['Authorization' => 'Bearer '.$this->plainToken];

    $this->discordAccount = SocialAccount::factory()->discord()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '111222333',
    ]);
});

it('persists Discord channel, mentions and embeds meta on store', function () {
    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Hello Discord',
            'social_account_id' => $this->discordAccount->id,
            'content_type' => ContentType::DiscordMessage->value,
            'meta' => [
                'channel_id' => '444555666',
                'mentions' => [['token' => '@everyone', 'label' => '@everyone']],
                'embeds' => [['title' => 'Release', 'color' => '#5865F2']],
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $this->discordAccount->id)->sole()->meta;

    // Assert nested keys survive validated() — the exact stripping bug this PR fixes.
    expect(data_get($meta, 'channel_id'))->toBe('444555666')
        ->and(data_get($meta, 'mentions.0.token'))->toBe('@everyone')
        ->and(data_get($meta, 'mentions.0.label'))->toBe('@everyone')
        ->and(data_get($meta, 'embeds.0.title'))->toBe('Release')
        ->and(data_get($meta, 'embeds.0.color'))->toBe('#5865F2');
});

it('persists the LinkedIn document_title meta on store', function () {
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Check our latest deck',
            'social_account_id' => $linkedin->id,
            'content_type' => ContentType::LinkedInPost->value,
            'meta' => ['document_title' => 'Q2 Report'],
        ])
        ->assertCreated();

    expect(Post::where('social_account_id', $linkedin->id)->sole()->meta['document_title'])->toBe('Q2 Report');
});

it('stores a LinkedIn comment as the thread reply and refuses a second one when scheduling', function () {
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $payload = fn (array $replies) => [
        'content' => 'Our launch',
        'social_account_id' => $linkedin->id,
        'content_type' => ContentType::LinkedInPost->value,
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'meta' => ['thread_replies' => $replies],
    ];

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), $payload([['text' => 'Link in the comments', 'media' => []]]))
        ->assertCreated()
        ->assertJsonPath('meta.thread_replies.0.text', 'Link in the comments');

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), $payload(['First', 'Second']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.thread_replies']);
});

it('refuses a post stored as a LinkedIn comment', function () {
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Our launch',
            'social_account_id' => $linkedin->id,
            'content_type' => ContentType::LinkedInComment->value,
        ])
        ->assertUnprocessable();

    expect(Post::query()->count())->toBe(0);
});

it('publishes a LinkedIn document post that has a PDF', function () {
    Queue::fake();

    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($linkedin, ContentType::LinkedInPost)->create([
        'user_id' => $this->user->id,
        'content' => 'Our latest deck',
        'media' => [[
            'id' => 'doc-1', 'path' => 'medias/deck.pdf', 'url' => 'https://example.com/deck.pdf',
            'type' => 'document', 'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertOk();

    Queue::assertPushed(PublishPost::class);
});

it('rejects publishing a LinkedIn post that mixes a PDF with an image', function () {
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($linkedin, ContentType::LinkedInPost)->create([
        'user_id' => $this->user->id,
        'media' => [
            ['id' => 'doc-1', 'path' => 'medias/deck.pdf', 'url' => 'https://example.com/deck.pdf', 'type' => 'document', 'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf'],
            ['id' => 'img-1', 'path' => 'medias/slide.jpg', 'url' => 'https://example.com/slide.jpg', 'type' => 'image', 'mime_type' => 'image/jpeg', 'original_filename' => 'slide.jpg'],
        ],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type']);
});

it('does not reject a Bluesky post whose stored video is a MOV', function () {
    Queue::fake();

    $bluesky = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Bluesky]);
    $post = Post::factory()->forAccount($bluesky, ContentType::BlueskyPost)->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'vid-1', 'path' => 'medias/clip.mov', 'url' => 'https://example.com/clip.mov',
            'type' => 'video', 'mime_type' => 'video/quicktime', 'original_filename' => 'clip.mov',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])
        ->assertSuccessful();
});

it('rejects unowned media on the legacy single-platform update payload', function () {
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($linkedin)->create(['user_id' => $this->user->id]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Draft->value,
            'media' => [['id' => (string) Str::uuid()]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['media.0.id']);

    expect($post->fresh()->media)->toBeEmpty();
});

it('rejects publishing when the uploaded video runs past the content type duration cap', function () {
    Storage::fake();
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramStory)->create(['user_id' => $this->user->id]);

    // Minimal MP4: ftyp + moov[mvhd v0, timescale 1, duration 90 s]. The server reads the duration itself.
    $mvhd = pack('N', 108).'mvhd'."\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', 1).pack('N', 90).str_repeat("\0", 80);
    $file = UploadedFile::fake()->createWithContent('story.mp4', pack('N', 16).'ftypisom'.pack('N', 0).pack('N', 8 + strlen($mvhd)).'moov'.$mvhd);
    $file->mimeTypeToReport = 'video/mp4';

    $this->withHeaders($this->headers + ['Accept' => 'application/json'])
        ->post(route('api.posts.store-media', $post), ['media' => $file])
        ->assertOk();

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type'])
        ->assertJsonFragment(['Video is 1min 30s long, but this post type allows up to 1min.']);
});

it('rejects publishing a Facebook post with a GIF', function () {
    $facebook = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Facebook]);
    $post = Post::factory()->forAccount($facebook, ContentType::FacebookPost)->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'gif-1', 'path' => 'medias/loop.gif', 'url' => 'https://example.com/loop.gif',
            'type' => 'image', 'mime_type' => 'image/gif', 'original_filename' => 'loop.gif',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content_type' => ContentType::FacebookPost->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type'])
        ->assertJsonFragment(['This platform does not accept GIF. Remove the GIF or choose a different network.']);
});

it('accepts scheduling a LinkedIn post with a GIF', function (Platform $platform, ContentType $type) {
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => $platform]);
    $post = Post::factory()->forAccount($linkedin, $type)->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'gif-1', 'path' => 'medias/loop.gif', 'url' => 'https://example.com/loop.gif',
            'type' => 'image', 'mime_type' => 'image/gif', 'original_filename' => 'loop.gif', 'size' => 2 * 1024 * 1024,
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'content_type' => $type->value,
        ])
        ->assertOk();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
})->with([
    'profile' => [Platform::LinkedIn, ContentType::LinkedInPost],
    'page' => [Platform::LinkedInPage, ContentType::LinkedInPagePost],
]);

it('rejects publishing an Instagram Reel whose stored video exceeds 300 MB', function () {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramReel)->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'vid-1', 'path' => 'medias/reel.mp4', 'url' => 'https://example.com/reel.mp4',
            'type' => 'video', 'mime_type' => 'video/mp4', 'original_filename' => 'reel.mp4',
            'size' => 900 * 1024 * 1024,
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'content_type' => trans('posts.form.warnings.video_too_large', ['max' => '300 MB', 'current' => '900.0 MB']),
        ]);

    expect($post->fresh()->status)->not->toBe(PostStatus::Publishing);
});

it('publishes a valid LinkedIn document without resubmitting content_type', function () {
    Queue::fake();

    $linkedin = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($linkedin, ContentType::LinkedInPost)->create([
        'user_id' => $this->user->id,
        'content' => 'Our deck',
        'media' => [[
            'id' => 'doc-1', 'path' => 'medias/deck.pdf', 'url' => 'https://example.com/deck.pdf',
            'type' => 'document', 'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
        ])
        ->assertOk();

    Queue::assertPushed(PublishPost::class);
});

it('rejects publishing a PDF to a platform that cannot take one', function () {
    $x = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::X]);
    $post = Post::factory()->forAccount($x, ContentType::XPost)->create([
        'user_id' => $this->user->id,
        'content' => 'Deck',
        'media' => [[
            'id' => 'doc-1', 'path' => 'medias/deck.pdf', 'url' => 'https://example.com/deck.pdf',
            'type' => 'document', 'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content_type' => ContentType::XPost->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type']);
});

it('persists per-platform meta across networks on store', function () {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);
    $tiktok = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::TikTok]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.batch.store'), [
            'status' => 'draft',
            'content' => 'Cross-platform',
            'destinations' => [
                ['social_account_id' => $instagram->id, 'content_type' => ContentType::InstagramFeed->value, 'meta' => ['is_ai_generated' => true]],
                ['social_account_id' => $pinterest->id, 'content_type' => ContentType::PinterestPin->value, 'meta' => ['board_id' => 'board-99']],
                ['social_account_id' => $tiktok->id, 'content_type' => ContentType::TikTokVideo->value, 'meta' => ['privacy_level' => PrivacyLevel::SelfOnly->value, 'allow_comments' => true]],
            ],
        ])
        ->assertCreated();

    expect(Post::where('social_account_id', $instagram->id)->sole()->meta['is_ai_generated'])->toBeTrue()
        ->and(Post::where('social_account_id', $pinterest->id)->sole()->meta['board_id'])->toBe('board-99')
        ->and(Post::where('social_account_id', $tiktok->id)->sole()->meta['privacy_level'])->toBe(PrivacyLevel::SelfOnly->value)
        ->and(Post::where('social_account_id', $tiktok->id)->sole()->meta['allow_comments'])->toBeTrue();
});

it('rejects an unknown TikTok privacy level on store', function () {
    $tiktok = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::TikTok]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Unknown privacy',
            'social_account_id' => $tiktok->id,
            'content_type' => ContentType::TikTokVideo->value,
            'meta' => ['privacy_level' => 'EVERYONE'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.privacy_level']);
});

it('allows saving a Discord draft without a channel', function () {
    $post = Post::factory()->forAccount($this->discordAccount)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Draft->value,
        ])
        ->assertOk();
});

it('rejects publishing without TikTok privacy and Pinterest board', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);
    $tiktok = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::TikTok]);
    $video = [[
        'id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4', 'url' => 'https://example.com/video.mp4',
        'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4',
    ]];
    $image = [[
        'id' => 'image-1', 'type' => 'image', 'path' => 'medias/pin.jpg', 'url' => 'https://example.com/pin.jpg',
        'mime_type' => 'image/jpeg', 'original_filename' => 'pin.jpg',
    ]];
    $pinterestPost = Post::factory()->forAccount($pinterest)->pinterest()->create(['user_id' => $this->user->id, 'media' => $image, 'meta' => []]);
    $tiktokPost = Post::factory()->forAccount($tiktok)->tiktok()->create(['user_id' => $this->user->id, 'media' => $video, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $pinterestPost), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.board_id']);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $tiktokPost), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.privacy_level']);
});

it('rejects publishing TikTok as self only branded content', function () {
    $tiktok = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::TikTok]);
    $post = Post::factory()->forAccount($tiktok)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => [
                'privacy_level' => PrivacyLevel::SelfOnly->value,
                'brand_content_toggle' => true,
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.privacy_level']);
});

it('rejects publishing a Discord post without a channel', function () {
    $post = Post::factory()->forAccount($this->discordAccount)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.channel_id']);
});

it('publishes a Discord post when the channel is set', function () {
    Queue::fake();

    $post = Post::factory()->forAccount($this->discordAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Ready for Discord',
        'meta' => [],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => ['channel_id' => '444555666'],
        ])
        ->assertOk();

    expect($post->fresh()->meta['channel_id'])->toBe('444555666');
    Queue::assertPushed(PublishPost::class);
});

it('persists Pinterest title and link meta on store', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Shared caption',
            'social_account_id' => $pinterest->id,
            'content_type' => ContentType::PinterestPin->value,
            'meta' => [
                'board_id' => 'board-1',
                'title' => 'Pin Title',
                'link' => 'https://example.com/product',
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $pinterest->id)->sole()->meta;

    expect(data_get($meta, 'board_id'))->toBe('board-1')
        ->and(data_get($meta, 'title'))->toBe('Pin Title')
        ->and(data_get($meta, 'link'))->toBe('https://example.com/product')
        ->and(array_key_exists('description', $meta))->toBeFalse();
});

it('updates Pinterest title and link meta', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);
    $post = Post::factory()->forAccount($pinterest)->create([
        'user_id' => $this->user->id,
        'content' => 'Shared caption',
        'meta' => ['board_id' => 'board-1'],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Draft->value,
            'meta' => [
                'board_id' => 'board-1',
                'title' => 'Updated Title',
                'link' => 'https://example.com/updated',
            ],
        ])
        ->assertOk();

    $meta = $post->fresh()->meta;

    expect(data_get($meta, 'title'))->toBe('Updated Title')
        ->and(data_get($meta, 'link'))->toBe('https://example.com/updated')
        ->and(data_get($meta, 'board_id'))->toBe('board-1');
});

it('rejects invalid Pinterest title and link on store', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Hello',
            'social_account_id' => $pinterest->id,
            'content_type' => ContentType::PinterestPin->value,
            'meta' => [
                'title' => str_repeat('t', 101),
                'link' => 'not-a-url',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.title' => __('posts.form.pinterest.title_max'),
            'meta.link' => __('posts.form.pinterest.link_invalid'),
        ]);
});

it('rejects non-http Pinterest links', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Hello',
            'social_account_id' => $pinterest->id,
            'content_type' => ContentType::PinterestPin->value,
            'meta' => ['link' => 'ftp://files.example.com/pin'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.link' => __('posts.form.pinterest.link_invalid'),
        ]);
});

it('rejects scheduling an independent Pinterest draft without a board when settings are omitted', function () {
    $pinterest = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Pinterest]);
    $image = Media::factory()->stored()->temporaryUpload($this->workspace)->create();
    $post = Post::factory()->forAccount($pinterest, ContentType::PinterestPin)->create([
        'user_id' => $this->user->id,
        'status' => PostStatus::Draft,
        'content' => 'A pin',
        'media' => [MediaItem::fromMedia($image)->toArray()],
        'meta' => [],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('meta.board_id');

    expect($post->fresh()->status)->toBe(PostStatus::Draft);
});

it('accepts changing an independent Instagram reel to a feed image during scheduling', function () {
    Storage::fake(null, ['url' => 'https://cdn.example.com']);
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $image = Media::factory()->stored()->temporaryUpload($this->workspace)->create();
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramReel)->create([
        'user_id' => $this->user->id,
        'status' => PostStatus::Draft,
        'content' => 'Instagram image',
        'media' => [MediaItem::fromMedia($image)->toArray()],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'content_type' => ContentType::InstagramFeed->value,
        ])
        ->assertOk();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled)
        ->and($post->fresh()->content_type)->toBe(ContentType::InstagramFeed);
});

it('persists Google Business topic_type and offer meta on store', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Big sale this week',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'OFFER',
                'offer' => ['coupon_code' => 'SAVE10'],
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $googleBusiness->id)->sole()->meta;

    expect(data_get($meta, 'topic_type'))->toBe('OFFER')
        ->and(data_get($meta, 'offer.coupon_code'))->toBe('SAVE10');
});

it('persists Google Business call_to_action meta on store', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Book a table tonight',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'call_to_action' => ['action_type' => 'BOOK', 'url' => 'https://example.com'],
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $googleBusiness->id)->sole()->meta;

    expect(data_get($meta, 'call_to_action.action_type'))->toBe('BOOK')
        ->and(data_get($meta, 'call_to_action.url'))->toBe('https://example.com');
});

it('persists Google Business event time meta on store', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Grand opening',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'EVENT',
                'event' => [
                    'title' => 'Grand Opening',
                    'start_date' => '2026-09-01',
                    'end_date' => '2026-09-02',
                    'start_time' => '09:00',
                    'end_time' => '17:00',
                ],
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $googleBusiness->id)->sole()->meta;

    expect(data_get($meta, 'event.title'))->toBe('Grand Opening')
        ->and(data_get($meta, 'event.start_date'))->toBe('2026-09-01')
        ->and(data_get($meta, 'event.end_date'))->toBe('2026-09-02')
        ->and(data_get($meta, 'event.start_time'))->toBe('09:00')
        ->and(data_get($meta, 'event.end_time'))->toBe('17:00');
});

it('persists Google Business offer redeem url and terms meta on store', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Big sale this week',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'offer' => [
                    'coupon_code' => 'SAVE10',
                    'redeem_online_url' => 'https://example.com/redeem',
                    'terms_conditions' => 'Some terms',
                ],
            ],
        ])
        ->assertCreated();

    $meta = Post::where('social_account_id', $googleBusiness->id)->sole()->meta;

    expect(data_get($meta, 'offer.coupon_code'))->toBe('SAVE10')
        ->and(data_get($meta, 'offer.redeem_online_url'))->toBe('https://example.com/redeem')
        ->and(data_get($meta, 'offer.terms_conditions'))->toBe('Some terms');
});

it('rejects a Google Business event title over the api cap on update', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Draft->value,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'EVENT',
                'event' => [
                    'title' => str_repeat('t', TopicType::TITLE_MAX_LENGTH + 1),
                    'start_date' => '2026-09-01',
                    'end_date' => '2026-09-02',
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.event.title' => __('posts.form.google_business.title_max'),
        ]);
});

it('rejects a Google Business event whose end date is before the start on update', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Draft->value,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'EVENT',
                'event' => ['title' => 'Sale', 'start_date' => '2026-09-10', 'end_date' => '2026-09-01'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.event.end_date' => __('posts.form.google_business.event_end_date_before_start'),
        ]);
});

it('rejects publishing a Google Business post with a GIF', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'gif-1', 'path' => 'medias/loop.gif', 'url' => 'https://example.com/loop.gif',
            'type' => 'image', 'mime_type' => 'image/gif', 'original_filename' => 'loop.gif',
        ]],
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content_type' => ContentType::GoogleBusinessPost->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type'])
        ->assertJsonFragment(['This platform does not accept GIF. Remove the GIF or choose a different network.']);
});

it('rejects a Google Business event title over the api cap on store', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Grand opening',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'EVENT',
                'event' => [
                    'title' => str_repeat('t', TopicType::TITLE_MAX_LENGTH + 1),
                    'start_date' => '2026-09-01',
                    'end_date' => '2026-09-02',
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.event.title' => __('posts.form.google_business.title_max'),
        ]);
});

it('rejects publishing a Google Business offer post without a title', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => ['topic_type' => 'OFFER', 'event' => ['start_date' => '2026-09-01', 'end_date' => '2026-09-02']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'meta.event.title' => __('posts.form.google_business.offer_title_required'),
        ]);
});

it('rejects publishing a Google Business event post without event fields', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => ['topic_type' => 'EVENT'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.event.title']);
});

it('rejects publishing a Google Business offer post without dates', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => ['topic_type' => 'OFFER', 'event' => ['title' => 'Summer Sale']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.event.start_date']);
});

it('rejects publishing a Google Business event with a same-day end time before start', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => [
                'topic_type' => 'EVENT',
                'event' => [
                    'title' => 'Sale',
                    'start_date' => '2026-09-01',
                    'end_date' => '2026-09-01',
                    'start_time' => '18:00',
                    'end_time' => '09:00',
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.event.end_time']);
});

it('rejects a Google Business GET_OFFER call to action', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)
        ->postJson(route('api.posts.store'), [
            'content' => 'Sale',
            'social_account_id' => $googleBusiness->id,
            'content_type' => ContentType::GoogleBusinessPost->value,
            'meta' => [
                'topic_type' => 'STANDARD',
                'call_to_action' => ['action_type' => 'GET_OFFER'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.call_to_action.action_type']);
});

it('rejects publishing a Google Business post with a url-needing cta and no url', function () {
    $googleBusiness = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($googleBusiness)->create(['user_id' => $this->user->id, 'meta' => []]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'meta' => ['topic_type' => 'STANDARD', 'call_to_action' => ['action_type' => 'BOOK']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['meta.call_to_action.url']);
});

it('persists youtube metadata on store and merges it on update', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $meta = [
        'title' => 'Title', 'category_id' => '27', 'privacy_status' => 'private', 'license' => 'youtube',
        'tags' => ['AI agents', 'MCP'], 'default_language' => 'zh-CN',
        'notify_subscribers' => false, 'embeddable' => true, 'made_for_kids' => false, 'is_ai_generated' => true,
    ];

    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Short title',
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => $meta,
    ])->assertCreated();
    $post = Post::findOrFail($response->json('id'));
    expect($post->meta)->toEqual($meta);
    $this->withHeaders($this->headers)->getJson(route('api.posts.show', $post))
        ->assertOk()
        ->assertJsonPath('meta.tags', ['AI agents', 'MCP'])
        ->assertJsonPath('meta.default_language', 'zh-CN');

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Draft->value,
        'meta' => ['privacy_status' => 'unlisted'],
    ])->assertOk();
    expect($post->fresh()->meta)->toEqual([...$meta, 'privacy_status' => 'unlisted']);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => 'draft',
        'meta' => ['tags' => [], 'default_language' => null],
    ])->assertOk();
    expect($post->fresh()->meta['tags'])->toBe([])
        ->and($post->fresh()->meta)->not->toHaveKey('default_language');
});

it('keeps youtube tags and language off an Instagram post in the same batch', function () {
    $youtube = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $meta = ['tags' => ['AI agents', 'MCP'], 'default_language' => 'en', 'is_ai_generated' => true];
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.batch.store'), [
        'status' => 'draft',
        'content' => 'Keep #hashtags here',
        'label_ids' => [$label->id],
        'destinations' => [
            ['social_account_id' => $youtube->id, 'content_type' => ContentType::YouTubeShort->value, 'meta' => $meta],
            ['social_account_id' => $instagram->id, 'content_type' => ContentType::InstagramFeed->value, 'meta' => $meta],
        ],
    ])->assertCreated();

    $short = Post::where('social_account_id', $youtube->id)->sole();
    expect($short->meta)->toEqual($meta)
        ->and($short->content)->toBe('Keep #hashtags here')
        ->and($short->labels->modelKeys())->toBe([$label->id]);
    expect(Post::where('social_account_id', $instagram->id)->sole()->meta)->toBe(['is_ai_generated' => true]);
});

it('returns 422 for malformed youtube keywords or unsupported languages without saving a draft', function (array $meta, string $field) {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'content' => 'Short',
        'meta' => $meta,
    ])->assertUnprocessable()->assertJsonValidationErrors("meta.{$field}");

    expect(Post::where('social_account_id', $account->id)->exists())->toBeFalse();
})->with([
    'string' => [['tags' => 'AI agents,MCP'], 'tags'],
    'named keys' => [['tags' => ['keyword' => 'MCP']], 'tags'],
    'number' => [['tags' => ['AI', 42]], 'tags'],
    'nested list' => [['tags' => [['AI']]], 'tags'],
    'blank tag' => [['tags' => [" \t"]], 'tags'],
    'multiline tag' => [['tags' => ["AI\nMCP"]], 'tags'],
    'duplicate tag' => [['tags' => ['MCP', 'mcp']], 'tags'],
    'single character' => [['tags' => ['é']], 'tags'],
    'over 100 characters' => [['tags' => [str_repeat('a', 101)]], 'tags'],
    'null list' => [['tags' => null], 'tags'],
    'unsupported code' => [['default_language' => 'zz'], 'default_language'],
]);

it('keeps 500 characters of youtube tags and refuses 501 on a scheduled post', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $video = Media::factory()->video()->stored()->temporaryUpload($this->workspace)->create(['meta' => ['duration' => 30]]);
    $tags = [str_repeat('a', 100), str_repeat('b', 100), str_repeat('c', 100), str_repeat('d', 100), str_repeat('🎬', 96)];
    $schedule = ['status' => 'scheduled', 'scheduled_at' => now()->addDay()->toIso8601String()];
    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        ...$schedule,
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'content' => 'Short',
        'media' => [['id' => $video->id]],
        'meta' => ['tags' => $tags, 'default_language' => 'en'],
    ])->assertCreated();
    $post = Post::findOrFail($response->json('id'));
    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        ...$schedule, 'meta' => ['title' => 'Revised title'],
    ])->assertOk()->assertJsonPath('meta.tags', $tags)->assertJsonPath('meta.default_language', 'en');
    $overflow = $tags;
    $overflow[4] .= '!';

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        ...$schedule, 'meta' => ['tags' => $overflow],
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.tags' => __('posts.form.youtube.tags_max')]);
    $this->withHeaders($this->headers)->getJson(route('api.posts.show', $post))
        ->assertOk()->assertJsonPath('meta.tags', $tags)->assertJsonPath('meta.default_language', 'en');
    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

it('rejects scheduling a youtube title with angle brackets', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account)->create([
        'user_id' => $this->user->id,
        'content' => 'Short',
        'status' => PostStatus::Draft,
        'media' => [['id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4']],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
        'meta' => ['title' => '<script>'],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.title');
});

it('requires a youtube title when the post has no text to take it from', function (string $content, array $meta, bool $allowed) {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account)->create([
        'user_id' => $this->user->id,
        'content' => $content,
        'status' => PostStatus::Draft,
        'media' => [['id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4']],
    ]);

    $response = $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
        'meta' => $meta,
    ]);

    if ($allowed) {
        $response->assertOk();

        return;
    }

    $response->assertUnprocessable()->assertJsonValidationErrors(['meta.title' => __('posts.form.youtube.title_required')]);
})->with([
    'no text and no title' => ['', [], false],
    'blank title and no text' => ['', ['title' => '   '], false],
    'a title without text' => ['', ['title' => 'My short'], true],
    'text without a title' => ['First line', [], true],
]);

it('saves a youtube draft without a title or text', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => '',
        'media' => [['id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4']],
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
    ])->assertJsonMissingValidationErrors('meta.title');
});

it('persists instagram options', function () {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    $meta = ['share_to_feed' => false, 'is_ai_generated' => true];

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Reel',
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramReel->value,
        'meta' => $meta,
    ])->assertCreated();
    expect(Post::where('social_account_id', $instagram->id)->sole()->meta)->toEqual($meta);
});

it('persists the facebook AI label', function (ContentType $contentType) {
    $facebook = SocialAccount::factory()->facebook()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Made with AI',
        'social_account_id' => $facebook->id,
        'content_type' => $contentType->value,
        'meta' => ['is_ai_generated' => true],
    ])->assertCreated();

    expect(Post::where('social_account_id', $facebook->id)->sole()->meta)->toEqual(['is_ai_generated' => true]);
})->with([ContentType::FacebookPost, ContentType::FacebookReel, ContentType::FacebookStory]);

it('stores an AI label sent as a number or text as a boolean', function (array $meta, bool $stored) {
    $facebook = SocialAccount::factory()->facebook()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Made with AI',
        'social_account_id' => $facebook->id,
        'content_type' => ContentType::FacebookPost->value,
        'meta' => $meta,
    ])->assertCreated();
    $post = Post::where('social_account_id', $facebook->id)->sole();

    expect($post->meta)->toBe(['is_ai_generated' => $stored]);

    $post->update(['meta' => []]);
    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), ['meta' => $meta])->assertOk();

    expect($post->fresh()->meta)->toBe(['is_ai_generated' => $stored]);
})->with([
    '1' => [['is_ai_generated' => 1], true],
    'text 1' => [['is_ai_generated' => '1'], true],
    '0' => [['is_ai_generated' => 0], false],
    'text 0' => [['is_ai_generated' => '0'], false],
]);

it('rejects a youtube title with angle brackets on a draft', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Short title',
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['title' => 'a <b>'],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.title');
});

it('stores a numeric youtube category id as a string', function () {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Short title',
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['category_id' => 27],
    ])->assertCreated();
    $post = Post::findOrFail($response->json('id'));

    expect($post->meta)->toEqual(['category_id' => '27']);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post->id), [
        'status' => PostStatus::Draft->value,
        'meta' => ['category_id' => 10],
    ])->assertOk();

    expect($post->fresh()->meta['category_id'])->toBe('10');
});

it('persists a dropped link preview', function () {
    $facebook = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Facebook]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Read https://example.com/article',
        'social_account_id' => $facebook->id,
        'content_type' => ContentType::FacebookPost->value,
        'meta' => ['link_preview' => false],
    ])->assertCreated();

    expect(Post::where('social_account_id', $facebook->id)->sole()->meta)->toEqual(['link_preview' => false]);
});

it('rejects a non-boolean link preview', function () {
    $facebook = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Facebook]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Read https://example.com/article',
        'social_account_id' => $facebook->id,
        'content_type' => ContentType::FacebookPost->value,
        'meta' => ['link_preview' => 'nope'],
    ])->assertUnprocessable();
});

it('rejects scheduling a threads ghost post that carries media', function () {
    $threads = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($threads)->create([
        'user_id' => $this->user->id,
        'content' => 'Boo',
        'status' => PostStatus::Draft,
        'media' => [['id' => 'm', 'type' => 'image', 'path' => 'medias/m.jpg', 'url' => 'https://example.com/m.jpg', 'mime_type' => 'image/jpeg']],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
        'content_type' => ContentType::ThreadsGhostPost->value,
    ])->assertUnprocessable()->assertJsonValidationErrors(['content_type' => __('posts.form.warnings.text_only')]);
});

it('persists a threads topic tag and rejects a dotted one', function () {
    $threads = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Hi',
        'social_account_id' => $threads->id,
        'content_type' => ContentType::ThreadsPost->value,
        'meta' => ['topic_tag' => 'laravel'],
    ])->assertCreated();
    expect(Post::where('social_account_id', $threads->id)->sole()->meta)->toEqual(['topic_tag' => 'laravel']);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Hi',
        'social_account_id' => $threads->id,
        'content_type' => ContentType::ThreadsPost->value,
        'meta' => ['topic_tag' => 'web.dev'],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.topic_tag');

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Hi',
        'social_account_id' => $threads->id,
        'content_type' => ContentType::ThreadsPost->value,
        'meta' => ['topic_tag' => str_repeat('a', 51)],
    ])->assertUnprocessable()->assertJsonValidationErrors('meta.topic_tag');
});

it('rejects scheduling an instagram caption with more than five hashtags', function () {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);

    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Launch #a #b #c #d #e #f',
        'status' => 'scheduled',
        'scheduled_at' => now()->addHour()->toIso8601String(),
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramFeed->value,
    ])->assertUnprocessable();

    expect(collect($response->json('errors'))->flatten()->implode(' '))
        ->toContain(__('posts.form.hashtags_exceed_platform', ['platform' => Platform::Instagram->label(), 'limit' => 5]));
});

it('schedules a stored instagram story with more than five hashtags', function () {
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramStory)->create([
        'user_id' => $this->user->id,
        'content' => 'Launch #a #b #c #d #e #f',
        'status' => PostStatus::Draft,
        'media' => [[
            'id' => 'video-1', 'type' => 'video', 'path' => 'medias/story.mp4', 'url' => 'https://example.com/story.mp4',
            'mime_type' => 'video/mp4', 'original_filename' => 'story.mp4',
        ]],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
    ])->assertOk();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

it('persists a mastodon content warning and counts it toward the limit when scheduling', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);
    $limit = Platform::Mastodon->maxContentLength();
    $destination = fn (string $warning): array => [
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['spoiler_text' => $warning],
    ];

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Toot',
        ...$destination('CW'),
    ])->assertCreated();
    expect(Post::where('social_account_id', $mastodon->id)->sole()->meta)->toEqual(['spoiler_text' => 'CW']);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => str_repeat('b', $limit - 9),
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        ...$destination(str_repeat('a', 10)),
    ])->assertUnprocessable();
});

it('rejects an array mastodon content warning with 422 when scheduling', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Toot',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['spoiler_text' => ['x']],
    ])->assertUnprocessable();
});

it('requires a mastodon visibility to schedule but not to save a draft', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);
    $destination = ['social_account_id' => $mastodon->id, 'content_type' => ContentType::MastodonPost->value];

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Toot',
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        ...$destination,
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.visibility']);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Draft toot',
        ...$destination,
    ])->assertCreated();

    expect(Post::where('social_account_id', $mastodon->id)->sole()->meta)->toEqual([]);
});

it('stores the mastodon visibility it is sent', function (Visibility $visibility) {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Toot',
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['visibility' => $visibility->value],
    ])->assertCreated();

    expect(Post::where('social_account_id', $mastodon->id)->sole()->meta)->toEqual(['visibility' => $visibility->value]);
})->with(Visibility::cases());

it('rejects a direct mastodon visibility', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Toot',
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['visibility' => 'direct'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.visibility']);
});

it('rejects a numeric link preview', function (mixed $value) {
    $facebook = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Facebook]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Read https://example.com/article',
        'social_account_id' => $facebook->id,
        'content_type' => ContentType::FacebookPost->value,
        'meta' => ['link_preview' => $value],
    ])->assertUnprocessable();

    expect(Post::where('social_account_id', $facebook->id)->exists())->toBeFalse();
})->with([0, '0', 1, '1']);

it('schedules a threads ghost post whose text carries a link', function () {
    $threads = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($threads)->create([
        'user_id' => $this->user->id,
        'content' => 'Boo',
        'status' => PostStatus::Draft,
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
        'content' => 'Read https://example.com/article',
        'content_type' => ContentType::ThreadsGhostPost->value,
    ])->assertOk();

    expect($post->fresh()->content_type)->toBe(ContentType::ThreadsGhostPost);
});

it('judges a threads topic tag without its leading hash and stores it stripped', function () {
    $threads = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);
    $tag = str_repeat('a', 50);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Hi',
        'social_account_id' => $threads->id,
        'content_type' => ContentType::ThreadsPost->value,
        'meta' => ['topic_tag' => "#{$tag}"],
    ])->assertCreated();
    expect(Post::where('social_account_id', $threads->id)->sole()->meta)->toEqual(['topic_tag' => $tag]);

    foreach (["#{$tag}a", '#', '#web.dev'] as $invalid) {
        $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
            'content' => 'Hi',
            'social_account_id' => $threads->id,
            'content_type' => ContentType::ThreadsPost->value,
            'meta' => ['topic_tag' => $invalid],
        ])->assertUnprocessable()->assertJsonValidationErrors(['meta.topic_tag' => __('posts.form.threads.topic_invalid')]);
    }
});

it('persists thread replies and rejects them where the network cannot chain when scheduling', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);
    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['thread_replies' => ['Two', 'Three']],
    ])->assertCreated();
    expect(Post::where('social_account_id', $mastodon->id)->sole()->meta)->toEqual(['thread_replies' => [['text' => 'Two', 'media' => []], ['text' => 'Three', 'media' => []]]]);

    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPost->value,
        'meta' => ['thread_replies' => ['Two']],
    ])->assertCreated();
    expect(Post::where('social_account_id', $x->id)->sole()->meta)->toEqual(['thread_replies' => [['text' => 'Two', 'media' => []]]]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPost->value,
        'meta' => ['thread_replies' => [str_repeat('a', 281)]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.thread_replies.0']);

    $telegram = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($telegram)->create([
        'user_id' => $this->user->id,
        'content' => 'Root',
        'status' => PostStatus::Draft,
        'meta' => ['thread_replies' => ['Two']],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addHour()->toIso8601String(),
    ])->assertUnprocessable();
});

it('stores each thread reply media with its reply, from an upload token', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $upload = Media::factory()->stored()->temporaryUpload($this->workspace)->create();

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPost->value,
        'meta' => ['thread_replies' => [
            ['text' => 'Two', 'media' => [['upload_token' => $upload->upload_token]]],
        ]],
    ])->assertCreated();

    $post = Post::where('social_account_id', $x->id)->sole();

    expect($post->meta['thread_replies'][0]['media'][0]['id'])->toBe($upload->id)
        ->and($upload->fresh()->post_id)->toBe($post->id)
        ->and($post->media)->toBe([]);
});

it('rejects a bluesky thread reply over the limit when scheduling', function () {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $bluesky->id,
        'content_type' => ContentType::BlueskyPost->value,
        'meta' => ['thread_replies' => ['ok', str_repeat('a', 301)]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.thread_replies.1' => __('posts.form.thread.reply_too_long', ['limit' => 300, 'over' => 1])]);
});

it('rejects more than 24 thread replies', function () {
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Root',
        'social_account_id' => $mastodon->id,
        'content_type' => ContentType::MastodonPost->value,
        'meta' => ['thread_replies' => array_fill(0, 25, 'Reply')],
    ])->assertUnprocessable()->assertJsonValidationErrors(['meta.thread_replies']);
});

it('persists instagram collaborators, trial reel and music', function () {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::InstagramFacebook]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Reel',
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramReel->value,
        'meta' => [
            'collaborators' => ['@alice', 'bob', 'Alice'],
            'trial_graduation' => 'MANUAL',
            'audio' => ['id' => '1234567890', 'title' => 'Song', 'artist' => 'Band'],
        ],
    ])->assertCreated();

    expect(Post::where('social_account_id', $instagram->id)->sole()->meta)->toEqual([
        'collaborators' => ['alice', 'bob'],
        'trial_graduation' => 'MANUAL',
        'audio' => ['id' => '1234567890', 'title' => 'Song', 'artist' => 'Band'],
    ]);
});

it('rejects invalid instagram collaborators and trial reels', function (array $meta, string $error) {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Reel',
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramReel->value,
        'meta' => $meta,
    ])->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'more than three' => [['collaborators' => ['a', 'b', 'c', 'd']], 'meta.collaborators'],
    'invalid username' => [['collaborators' => ['not a user']], 'meta.collaborators.0'],
    'unknown strategy' => [['trial_graduation' => 'SOMETIMES'], 'meta.trial_graduation'],
]);

it('rejects publishing instagram music without Facebook and a trial reel with collaborators', function (Platform $platform, array $meta, string $error) {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => $platform]);
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramReel)->create([
        'user_id' => $this->user->id,
        'content' => 'Reel',
        'status' => PostStatus::Draft,
        'media' => [[
            'id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4', 'url' => 'https://example.com/video.mp4',
            'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4',
        ]],
        'meta' => $meta,
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($error);
})->with([
    'music on instagram login' => [Platform::Instagram, ['audio' => ['id' => '1234567890']], 'meta.audio'],
    'music without id' => [Platform::InstagramFacebook, ['audio' => ['title' => 'Song']], 'meta.audio.id'],
    'trial with collaborators' => [Platform::InstagramFacebook, ['collaborators' => ['alice'], 'trial_graduation' => 'MANUAL'], 'meta.trial_graduation'],
]);

it('ignores instagram reel-only meta on a feed post', function (Platform $platform, array $meta) {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => $platform]);
    $post = Post::factory()->forAccount($instagram, ContentType::InstagramFeed)->create([
        'user_id' => $this->user->id,
        'content' => 'Feed post',
        'status' => PostStatus::Draft,
        'media' => [[
            'id' => 'image-1', 'type' => 'image', 'path' => 'medias/photo.jpg', 'url' => 'https://example.com/photo.jpg',
            'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg',
        ]],
        'meta' => $meta,
    ]);

    $this->withHeaders($this->headers)
        ->putJson(route('api.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])
        ->assertOk();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
})->with([
    'music on instagram login' => [Platform::Instagram, ['audio' => ['id' => '1234567890']]],
    'trial with collaborators' => [Platform::InstagramFacebook, ['collaborators' => ['alice'], 'trial_graduation' => 'MANUAL']],
]);

it('refuses scheduling a new instagram login reel with music, alone and in a batch', function (string $route, array $payload, string $error) {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    $upload = Media::factory()->temporaryUpload($this->workspace)->stored()->video()->create();
    $destination = [
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramReel->value,
        'meta' => ['audio' => ['id' => '1234567890']],
    ];

    $this->withHeaders($this->headers)
        ->postJson(route($route), [
            'content' => 'Reel',
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'media' => [['upload_token' => $upload->upload_token]],
            ...($payload === [] ? $destination : ['destinations' => [$destination]]),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$error => __('posts.form.instagram.music.requires_facebook')]);

    expect(Post::query()->where('social_account_id', $instagram->id)->exists())->toBeFalse();
})->with([
    'single post' => ['api.posts.store', [], 'meta.audio'],
    'batch' => ['api.posts.batch.store', ['batch' => true], 'destinations.0.meta.audio'],
]);

it('refuses music volumes outside 0 to 100, a cover that is not a link and a track id that is not numeric', function (array $audio, string $error) {
    $instagram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::InstagramFacebook]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Reel',
        'social_account_id' => $instagram->id,
        'content_type' => ContentType::InstagramReel->value,
        'meta' => ['audio' => ['id' => '1234567890', ...$audio]],
    ])->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'music volume above 100' => [['audio_volume' => 101], 'meta.audio.audio_volume'],
    'video volume below 0' => [['video_volume' => -1], 'meta.audio.video_volume'],
    'cover not a link' => [['cover_url' => 'not a link'], 'meta.audio.cover_url'],
    'track id not numeric' => [['id' => 'abc'], 'meta.audio.id'],
]);

it('creates an x poll draft and stores its poll', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Tabs or spaces?',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => [' Yes ', '', 'No'], 'duration_minutes' => '60']],
    ])->assertCreated();

    expect(Post::where('social_account_id', $x->id)->sole()->meta['poll'])
        ->toEqual(['options' => ['Yes', 'No'], 'duration_minutes' => 60]);
});

it('rejects an x poll with invalid choices or length', function (array $poll, string $error) {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Tabs or spaces?',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => $poll],
    ])->assertUnprocessable()->assertJsonValidationErrors($error);

    $this->assertDatabaseMissing(Post::class, ['social_account_id' => $x->id]);
})->with([
    'five options' => [['options' => ['a', 'b', 'c', 'd', 'e'], 'duration_minutes' => 60], 'meta.poll.options'],
    'option over 25 characters' => [['options' => [Str::repeat('a', 26), 'b'], 'duration_minutes' => 60], 'meta.poll.options.0'],
    'duration below 5' => [['options' => ['a', 'b'], 'duration_minutes' => 4], 'meta.poll.duration_minutes'],
    'duration above 10080' => [['options' => ['a', 'b'], 'duration_minutes' => 10081], 'meta.poll.duration_minutes'],
    'duration not a number' => [['options' => ['a', 'b'], 'duration_minutes' => 'abc'], 'meta.poll.duration_minutes'],
    'repeated option ignoring case' => [['options' => ['Yes', ' yes'], 'duration_minutes' => 60], 'meta.poll.options'],
]);

it('explains what is wrong with an x poll in plain words', function (mixed $poll, string $error, string $message) {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Tabs or spaces?',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => $poll],
    ])->assertUnprocessable()->assertJsonValidationErrors([$error => $message]);
})->with([
    'choice over 25 characters' => [['options' => [Str::repeat('a', 26), 'b'], 'duration_minutes' => 60], 'meta.poll.options.0', 'Each poll choice can have up to 25 characters. Shorten the longer one.'],
    'five options' => [['options' => ['a', 'b', 'c', 'd', 'e'], 'duration_minutes' => 60], 'meta.poll.options', 'A poll can have up to 4 choices. Remove the extra ones.'],
    'duration above 10080' => [['options' => ['a', 'b'], 'duration_minutes' => 10081], 'meta.poll.duration_minutes', 'A poll can stay open from 5 minutes to 7 days. Choose a length in that range.'],
    'poll that is not an object' => ['Yes or no', 'meta.poll', 'Send the poll with its choices (options) and, on X and Mastodon, its length (duration_minutes).'],
    'choices sent as text' => [['options' => 'Yes, No', 'duration_minutes' => 60], 'meta.poll.options', 'Send the poll choices as a list of text.'],
    'a choice that is not text' => [['options' => ['Yes', ['No']], 'duration_minutes' => 60], 'meta.poll.options.1', 'Each poll choice must be text.'],
]);

it('cannot schedule an incomplete x poll', function (string $content, ?array $poll, string $error) {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => $content,
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => blank($poll) ? [] : ['poll' => $poll],
    ])->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'no poll' => ['Question', null, 'meta.poll.options'],
    'one blank option' => ['Question', ['options' => ['Yes', ''], 'duration_minutes' => 60], 'meta.poll.options'],
    'no duration' => ['Question', ['options' => ['Yes', 'No']], 'meta.poll.duration_minutes'],
    'no question' => ['', ['options' => ['Yes', 'No'], 'duration_minutes' => 60], 'content'],
]);

it('asks for the question of an x poll scheduled without text', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => '',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['content' => 'Write your poll question in the post text.']);
});

it('measures x poll choices after blanks and spaces are dropped', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $exactly25 = Str::repeat('a', XPoll::OPTION_MAX_LENGTH);

    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Pick one',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Yes', 'No', 'Maybe', "  {$exactly25}  ", ''], 'duration_minutes' => 60]],
    ])->assertCreated();

    expect(data_get(Post::query()->findOrFail($response->json('id'))->meta, 'poll.options'))
        ->toBe(['Yes', 'No', 'Maybe', $exactly25]);
});

it('saves an incomplete x poll as a draft', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Question',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Yes']]],
    ])->assertCreated();
});

it('schedules a complete x poll', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Question',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 1440]],
    ])->assertCreated();

    expect(Post::where('social_account_id', $x->id)->sole()->status)->toBe(PostStatus::Scheduled);
});

it('does not store a poll on an x post', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Plain post',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPost->value,
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
    ])->assertCreated();

    expect(Post::where('social_account_id', $x->id)->sole()->meta)->not->toHaveKey('poll');
});

it('drops the stored poll when an x poll becomes an x post', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($x, ContentType::XPoll)->create([
        'user_id' => $this->user->id,
        'content' => 'Question',
        'status' => PostStatus::Draft,
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'content_type' => ContentType::XPost->value,
    ])->assertOk();

    expect($post->fresh()->meta)->not->toHaveKey('poll');
});

it('refuses media on an x poll', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $upload = Media::factory()->temporaryUpload($this->workspace)->stored()->create();

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Question',
        'status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        'media' => [['upload_token' => $upload->upload_token]],
    ])->assertUnprocessable();

    $this->assertDatabaseMissing(Post::class, ['social_account_id' => $x->id]);
});

it('refuses to attach media to a poll', function (ContentType $type) {
    $account = SocialAccount::factory()->{$type->platform()->value}()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account, $type)->create(['user_id' => $this->user->id, 'status' => PostStatus::Draft]);
    $upload = Media::factory()->temporaryUpload($this->workspace)->stored()->create();
    $storedMedia = Media::query()->count();
    Http::fake();

    $this->withHeaders($this->headers)->postJson(route('api.posts.store-media', $post), [
        'media' => UploadedFile::fake()->image('photo.jpg'),
    ])->assertUnprocessable()->assertJsonValidationErrors(['media' => __('posts.errors.media_not_accepted')]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.attach-media-from-upload', $post), [
        'upload_token' => $upload->upload_token,
    ])->assertUnprocessable()->assertJsonValidationErrors(['media' => __('posts.errors.media_not_accepted')]);

    $this->withHeaders($this->headers)->postJson(route('api.posts.attach-media-from-url', $post), [
        'urls' => [['url' => 'https://example.com/photo.png']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['urls' => __('posts.errors.media_not_accepted')]);

    expect($post->fresh()->media)->toBeEmpty()
        ->and(Media::query()->count())->toBe($storedMedia);
    Http::assertNothingSent();
})->with([
    'x' => [ContentType::XPoll],
    'mastodon' => [ContentType::MastodonPoll],
    'threads' => [ContentType::ThreadsPoll],
]);

it('still saves a threads ghost post draft with media and attaches media to it, the poll rules being x only', function () {
    $threads = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);
    $draft = Media::factory()->temporaryUpload($this->workspace)->stored()->create();
    $attached = Media::factory()->temporaryUpload($this->workspace)->stored()->create();

    $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Boo',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $threads->id,
        'content_type' => ContentType::ThreadsGhostPost->value,
        'media' => [['upload_token' => $draft->upload_token]],
    ])->assertCreated();
    $post = Post::where('social_account_id', $threads->id)->sole();

    $this->withHeaders($this->headers)->postJson(route('api.posts.attach-media-from-upload', $post), [
        'upload_token' => $attached->upload_token,
    ])->assertOk();

    expect($post->fresh()->media)->toHaveCount(2);
});

it('returns the poll of an x poll it creates and updates', function () {
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->withHeaders($this->headers)->postJson(route('api.posts.store'), [
        'content' => 'Tabs or spaces?',
        'status' => PostStatus::Draft->value,
        'social_account_id' => $x->id,
        'content_type' => ContentType::XPoll->value,
        'meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60]],
    ])->assertCreated()
        ->assertJsonPath('content_type', ContentType::XPoll->value)
        ->assertJsonPath('meta.poll.options', ['Tabs', 'Spaces'])
        ->assertJsonPath('meta.poll.duration_minutes', 60);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $response->json('id')), [
        'meta' => ['poll' => ['duration_minutes' => 4320]],
    ])->assertOk()
        ->assertJsonPath('content_type', ContentType::XPoll->value)
        ->assertJsonPath('meta.poll.options', ['Tabs', 'Spaces'])
        ->assertJsonPath('meta.poll.duration_minutes', 4320);

    $this->withHeaders($this->headers)->getJson(route('api.posts.show', $response->json('id')))
        ->assertOk()
        ->assertJsonPath('meta.poll.duration_minutes', 4320);
});

it('keeps a scheduled x poll scheduled with its choices when only its length changes', function () {
    Queue::fake();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($x, ContentType::XPoll)->scheduled()->create([
        'user_id' => $this->user->id,
        'content' => 'Tabs or spaces?',
        'meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 1440]],
    ]);

    $this->withHeaders($this->headers)->putJson(route('api.posts.update', $post), [
        'meta' => ['poll' => ['duration_minutes' => 60]],
    ])->assertOk();

    expect($post->fresh())
        ->status->toBe(PostStatus::Scheduled)
        ->content_type->toBe(ContentType::XPoll)
        ->meta->toEqual(['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60]]);
});

it('still attaches media to a draft without a channel', function () {
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'status' => PostStatus::Draft]);
    $upload = Media::factory()->temporaryUpload($this->workspace)->stored()->create();

    $this->withHeaders($this->headers)->postJson(route('api.posts.attach-media-from-upload', $post), [
        'upload_token' => $upload->upload_token,
    ])->assertSuccessful();

    expect($post->fresh())->content_type->toBeNull()->media->toHaveCount(1);
});
