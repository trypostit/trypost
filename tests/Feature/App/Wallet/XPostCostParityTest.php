<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\ContentSanitizer;
use App\Support\LinkTlds;
use App\Support\ThreadReplies;
use App\Support\Wallet\XPublishCost;
use Symfony\Component\Process\Process;

/**
 * @return array<string, mixed>
 */
function parityImage(string $id, ?string $altText = null): array
{
    return [
        'id' => $id,
        'path' => "media/photos/{$id}.jpg",
        'url' => "https://example.com/media/photos/{$id}.jpg",
        'mime_type' => 'image/jpeg',
        'meta' => filled($altText) ? ['alt_text' => $altText] : [],
    ];
}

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
 * The segments the composer prices: each post's text as X receives it, its
 * media and whether it is a poll.
 *
 * @return list<array{text: string, media: list<array<string, mixed>>, poll: bool}>
 */
function composerSegments(Post $post): array
{
    $sanitizer = app(ContentSanitizer::class);

    return [
        ['text' => $sanitizer->sanitize((string) $post->content, Platform::X), 'media' => $post->media ?? [], 'poll' => $post->content_type === ContentType::XPoll],
        ...array_map(fn (array $reply): array => [
            'text' => $sanitizer->sanitize($reply['text'], Platform::X),
            'media' => $reply['media'],
            'poll' => filled(data_get($reply, 'poll')),
        ], ThreadReplies::of($post->meta)),
    ];
}

test('the composer prices an X post as the publisher charges it', function () {
    config()->set('trypost.self_hosted', false);
    $account = SocialAccount::factory()->x()->create();
    $poll = ['options' => ['Red', 'Blue'], 'duration_minutes' => 60];

    $cases = [
        'plain' => ['content' => 'Hello from X!'],
        'scheme' => ['content' => 'Read https://acme.com/post'],
        'bare host' => ['content' => 'Read acme.com'],
        'not a domain' => ['content' => 'Built with Node.js'],
        'markup' => ['content' => '<p>Read <strong>acme.com</strong></p>'],
        'alt text' => ['content' => 'Bikes', 'media' => [parityImage('a', 'a red bike'), parityImage('b'), parityImage('c', '   '), parityVideo('d')]],
        'poll' => ['content' => 'Which one?', 'content_type' => ContentType::XPoll, 'meta' => ['poll' => $poll]],
        'thread' => ['content' => 'Read https://acme.com', 'media' => [parityImage('e', 'alt')], 'meta' => ['thread_replies' => [
            ['text' => 'Second', 'media' => []],
            ['text' => 'See acme.io', 'media' => [parityImage('f', 'reply alt')]],
            ['text' => '', 'media' => [parityImage('g')]],
            ['text' => 'Which one?', 'media' => [], 'poll' => $poll],
        ]]],
    ];

    $posts = array_map(fn (array $attributes): Post => Post::factory()->forAccount($account)->create([
        'content_type' => ContentType::XPost,
        ...$attributes,
    ])->fresh(), $cases);

    $corpusPath = tempnam(sys_get_temp_dir(), 'xcost').'.json';
    file_put_contents($corpusPath, json_encode(array_values(array_map(composerSegments(...), $posts)), JSON_THROW_ON_ERROR));
    $tldsPath = tempnam(sys_get_temp_dir(), 'tlds').'.json';
    file_put_contents($tldsPath, json_encode(LinkTlds::all(), JSON_THROW_ON_ERROR));

    $process = new Process(['node', base_path('tests/fixtures/x-post-cost-harness.ts'), resource_path('js'), $tldsPath, $corpusPath]);
    $process->run();
    unlink($corpusPath);
    unlink($tldsPath);

    if (! $process->isSuccessful()) {
        $this->markTestSkipped('node is unavailable: '.$process->getErrorOutput());
    }

    $fromPhp = array_map(XPublishCost::remainingMicros(...), $posts);
    $fromTypeScript = array_combine(array_keys($cases), json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));

    expect($fromTypeScript)->toBe($fromPhp)
        ->and($fromPhp)->toMatchArray(['plain' => 15_000, 'scheme' => 200_000, 'bare host' => 200_000, 'not a domain' => 15_000, 'alt text' => 20_000]);
});
