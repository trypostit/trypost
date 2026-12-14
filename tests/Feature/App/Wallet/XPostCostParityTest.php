<?php

declare(strict_types=1);

use App\Actions\Wallet\PriceUnpaidXPost;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Http\Resources\App\HandleInertiaRequests\XPublishPricesResource;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\ContentSanitizer;
use App\Support\LinkTlds;
use App\Support\ThreadReplies;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * @return array<string, mixed>
 */
function parityVideo(string $id): array
{
    return [
        'id' => $id,
        'path' => "media/videos/{$id}.mp4",
        'url' => "https://example.com/media/videos/{$id}.mp4",
        'mime_type' => 'video/mp4',
        'meta' => ['alt_text' => 'a video'],
    ];
}

/**
 * @return list<array{text: string, media: list<array<string, mixed>>, isPoll: bool}>
 */
function composerSegments(Post $post): array
{
    $sanitizer = app(ContentSanitizer::class);

    return [
        ['text' => $sanitizer->sanitize((string) $post->content, Platform::X), 'media' => $post->media ?? [], 'isPoll' => $post->content_type === ContentType::XPoll],
        ...Arr::map(ThreadReplies::of($post->meta), fn (array $reply): array => [
            'text' => $sanitizer->sanitize(data_get($reply, 'text'), Platform::X),
            'media' => data_get($reply, 'media'),
            'isPoll' => filled(data_get($reply, 'poll')),
        ]),
    ];
}

test('the composer prices an X post as the publisher charges it', function () {
    $account = SocialAccount::factory()->x()->create();
    $poll = ['options' => ['Red', 'Blue'], 'duration_minutes' => 60];

    $cases = [
        'plain' => ['content' => 'Hello from X!'],
        'scheme' => ['content' => 'Read https://acme.com/post'],
        'bare host' => ['content' => 'Read acme.com'],
        'not a domain' => ['content' => 'Built with Node.js'],
        'markup' => ['content' => '<p>Read <strong>acme.com</strong></p>'],
        'alt text' => ['content' => 'Bikes', 'media' => [imageMedia('a', 'a red bike'), imageMedia('b'), imageMedia('c', '   '), parityVideo('d')]],
        'poll' => ['content' => 'Which one?', 'content_type' => ContentType::XPoll, 'meta' => ['poll' => $poll]],
        'thread' => ['content' => 'Read https://acme.com', 'media' => [imageMedia('e', 'alt')], 'meta' => ['thread_replies' => [
            ['text' => 'Second', 'media' => []],
            ['text' => 'See acme.io', 'media' => [imageMedia('f', 'reply alt')]],
            ['text' => '', 'media' => [imageMedia('g')]],
            ['text' => 'Which one?', 'media' => [], 'poll' => $poll],
        ]]],
    ];

    $posts = Arr::map($cases, fn (array $attributes): Post => Post::factory()->forAccount($account)->create([
        'content_type' => ContentType::XPost,
        ...$attributes,
    ])->fresh());

    $node = (new ExecutableFinder)->find('node');

    if (blank($node)) {
        $this->markTestSkipped('node is unavailable');
    }

    $corpusPath = parityTempPath('xcost');
    $tldsPath = parityTempPath('tlds');
    $pricesPath = parityTempPath('xprices');

    try {
        File::put($corpusPath, collect($posts)->map(fn (Post $post): array => composerSegments($post))->values()->toJson(JSON_THROW_ON_ERROR));
        File::put($tldsPath, collect(LinkTlds::all())->toJson(JSON_THROW_ON_ERROR));
        File::put($pricesPath, collect(XPublishPricesResource::make(null)->resolve())->toJson(JSON_THROW_ON_ERROR));

        $process = (new Process([$node, base_path('tests/fixtures/x-post-cost-harness.ts'), resource_path('js'), $tldsPath, $pricesPath, $corpusPath]))->mustRun();
    } finally {
        File::delete([$corpusPath, $tldsPath, $pricesPath]);
    }

    $fromPhp = Arr::map($posts, fn (Post $post): int => app(PriceUnpaidXPost::class)->execute($post));
    $fromTypeScript = collect($cases)->keys()->combine(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->all();

    expect($fromTypeScript)->toBe($fromPhp)
        ->and($fromPhp)->toMatchArray(['plain' => 15_000, 'scheme' => 200_000, 'bare host' => 200_000, 'not a domain' => 15_000, 'alt text' => 20_000]);
});
