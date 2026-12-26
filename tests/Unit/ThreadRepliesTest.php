<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Support\ChannelPermissions;
use App\Support\PostPlatformMetaRules;
use App\Support\Social\ThreadProgress;
use App\Support\ThreadReplies;
use Illuminate\Support\Str;

test('instagram feed posts and reels take one text comment and stories take none', function (Platform $platform): void {
    config(["trypost.platforms.{$platform->value}.scopes" => ChannelPermissions::missingFrom([], $platform, GatedFeature::ThreadReplies)]);
    $comment = ['thread_replies' => [Str::repeat('é', 2200)]];

    expect(ThreadReplies::violation($platform, ContentType::InstagramFeed, $comment))->toBeNull()
        ->and(ThreadReplies::violation($platform, ContentType::InstagramReel, $comment))->toBeNull()
        ->and(ThreadReplies::violation($platform, ContentType::InstagramStory, $comment))
        ->toBe(['thread_replies', __('posts.form.thread.instagram_story')])
        ->and(ThreadReplies::violation($platform, ContentType::InstagramFeed, ['thread_replies' => ['One', 'Two']]))
        ->toBe(['thread_replies', trans_choice('posts.form.thread.too_many', 1, ['max' => 1])])
        ->and(ThreadReplies::violation($platform, ContentType::InstagramFeed, ['thread_replies' => [' ']]))
        ->toBe(['thread_replies.0', __('posts.form.thread.comment_empty')])
        ->and(ThreadReplies::violation($platform, ContentType::InstagramFeed, ['thread_replies' => [Str::repeat('é', 2201)]]))
        ->toBe(['thread_replies.0', __('posts.form.thread.comment_too_long', ['limit' => 2200, 'over' => 1])]);

    expect(ThreadReplies::mediaErrors($platform, ['thread_replies' => [['text' => 'Photo', 'media' => [['id' => 'image']]]]], null))
        ->toBe(['thread_replies.0.media' => __('posts.form.warnings.max_files_exceeded', ['max' => 0, 'current' => 1])]);
})->with([Platform::Instagram, Platform::InstagramFacebook]);

test('thread replies are checked per network', function (Platform $platform, array $replies, ?string $field, array $meta = []): void {
    $violation = PostPlatformMetaRules::requiredMetaViolation($platform, [...$meta, 'thread_replies' => $replies]);

    expect($violation === null ? null : $violation[0])->toBe($field);
})->with([
    'x replies fit' => [Platform::X, [Str::repeat('a', 280)], null],
    'x 280' => [Platform::X, [Str::repeat('a', 281)], 'thread_replies.0'],
    'mastodon replies fit' => [Platform::Mastodon, ['second', 'third'], null, ['visibility' => 'public']],
    'bluesky replies fit' => [Platform::Bluesky, [Str::repeat('a', 300)], null],
    'bluesky 300' => [Platform::Bluesky, [Str::repeat('a', 301)], 'thread_replies.0'],
    'mastodon 500' => [Platform::Mastodon, ['ok', Str::repeat('a', 501)], 'thread_replies.1'],
    'mastodon reply plus warning' => [Platform::Mastodon, [Str::repeat('a', 495)], 'thread_replies.0', ['spoiler_text' => 'Ten chars!']],
    'mastodon reply poll question fits' => [Platform::Mastodon, [['text' => Str::repeat('a', 500), 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]]], null, ['visibility' => 'public']],
    'mastodon reply poll question 500' => [Platform::Mastodon, [['text' => Str::repeat('a', 501), 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]]], 'thread_replies.0'],
    'mastodon reply poll question plus warning' => [Platform::Mastodon, [['text' => Str::repeat('a', 495), 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]]], 'thread_replies.0', ['spoiler_text' => 'Ten chars!']],
    'blank reply' => [Platform::Mastodon, ['  '], 'thread_replies.0'],
    'blank reply object' => [Platform::X, [['text' => ' ', 'media' => []]], 'thread_replies.0'],
    'media-only reply' => [Platform::X, [['text' => '', 'media' => [['id' => 'image']]]], null],
    'reply object over the limit' => [Platform::X, [['text' => Str::repeat('a', 281), 'media' => [['id' => 'image']]]], 'thread_replies.0'],
    'threads replies fit' => [Platform::Threads, [Str::repeat('a', 500)], null],
    'threads 500' => [Platform::Threads, [Str::repeat('a', 501)], 'thread_replies.0'],
    'threads reply poll question fits' => [Platform::Threads, [['text' => 'Tabs or spaces?', 'media' => [], 'poll' => ['options' => ['Tabs', 'Spaces']]]], null],
    'telegram cannot chain' => [Platform::Telegram, ['second'], 'thread_replies'],
    'linkedin comment fits' => [Platform::LinkedIn, [Str::repeat('a', 3000)], null],
    'linkedin page comment fits' => [Platform::LinkedInPage, ['Link in the comments'], null],
    'linkedin comment 3000' => [Platform::LinkedIn, [Str::repeat('a', 3001)], 'thread_replies.0'],
    'linkedin takes one comment' => [Platform::LinkedIn, ['first', 'second'], 'thread_replies'],
    'empty list ignored' => [Platform::Telegram, [], null],
]);

test('instagram without the comments permission names comments, not a thread', function (): void {
    config(['trypost.platforms.instagram-facebook.scopes' => ['instagram_basic', 'instagram_content_publish']]);

    expect(ThreadReplies::violation(Platform::InstagramFacebook, ContentType::InstagramFeed, ['thread_replies' => ['First comment']]))
        ->toBe(['thread_replies', __('posts.form.thread.comment_unsupported')]);
});

test('a thread violation comes before the network own required meta', function (): void {
    expect(PostPlatformMetaRules::requiredMetaViolation(Platform::Pinterest, ['thread_replies' => ['second']]))
        ->toBe(['thread_replies', __('posts.form.thread.unsupported')]);
});

test('resume keeps the longest matching prefix', function (): void {
    $stored = [ThreadProgress::KEY => [
        ['hash' => 'h0', 'id' => '1'],
        ['hash' => 'h1', 'id' => '2'],
        ['hash' => 'h2', 'id' => '3'],
    ]];

    expect(ThreadProgress::resumable($stored, ['h1', 'h2', 'h3']))->toHaveCount(3)
        ->and(ThreadProgress::resumable($stored, ['changed', 'h2']))->toBe([['hash' => 'h0', 'id' => '1']])
        ->and(ThreadProgress::resumable($stored, []))->toBe([['hash' => 'h0', 'id' => '1']])
        ->and(ThreadProgress::resumable(null, ['h1']))->toBe([]);
});

test('a thread resumes only up to the first missing position', function (): void {
    $root = ['hash' => 'h0', 'id' => '1'];
    $reply = ['hash' => 'h2', 'id' => '3'];
    $context = [ThreadProgress::KEY => [0 => $root, 2 => $reply]];

    expect(ThreadProgress::resumable($context, ['h1', 'h2']))->toBe([$root])
        ->and(ThreadProgress::resumable([ThreadProgress::KEY => [2 => $reply]], ['h1', 'h2']))->toBe([]);
});

test('a published root needs its remote id and a recorded hash', function (array $root, bool $published): void {
    expect(ThreadProgress::hasPublishedRoot([ThreadProgress::KEY => [$root]]))->toBe($published);
})->with([
    'complete root' => [['hash' => 'h0', 'id' => '1'], true],
    'missing remote id' => [['hash' => 'h0'], false],
    'blank hash' => [['hash' => ' ', 'id' => '1'], false],
]);

test('a segment without a poll keeps the checkpoint hash it had before polls, and a poll changes it', function (): void {
    $poll = ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60];

    $media = collect([MediaItem::fromArray(['id' => 'm1', 'path' => 'm1.jpg', 'url' => 'u'])]);

    expect(ThreadProgress::hash('two', $media))->toBe(sha1((string) json_encode(['two', ['m1']])))
        ->and(ThreadProgress::hash('two', $media, null))->toBe(ThreadProgress::hash('two', $media))
        ->and(ThreadProgress::hash('two', $media, $poll))->toBe(sha1((string) json_encode(['two', ['m1'], $poll])))
        ->and(ThreadProgress::hash('two', $media, $poll))->not->toBe(ThreadProgress::hash('two', $media));
});

test('a segment without a visibility keeps its checkpoint hash, and each visibility changes it', function (): void {
    expect(ThreadProgress::hash('two', visibility: null))->toBe(ThreadProgress::hash('two'))
        ->and(ThreadProgress::hash('two', visibility: 'unlisted'))->toBe(sha1((string) json_encode(['two', [], ['visibility' => 'unlisted']])))
        ->and(ThreadProgress::hash('two', visibility: 'unlisted'))->not->toBe(ThreadProgress::hash('two'))
        ->and(ThreadProgress::hash('two', visibility: 'unlisted'))->not->toBe(ThreadProgress::hash('two', visibility: 'private'));
});

test('thread_replies has a rule so validated() keeps it', function (): void {
    expect(PostPlatformMetaRules::rules())->toHaveKeys(['meta.thread_replies', 'meta.thread_replies.*'])
        ->and(ThreadReplies::supports(Platform::X))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::Mastodon))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::Bluesky))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::LinkedIn))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::LinkedInPage))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::Threads))->toBeTrue()
        ->and(ThreadReplies::supports(Platform::Telegram))->toBeFalse();
});

test('a linkedin post takes one comment while the other threads take up to 24 replies', function (): void {
    expect(ThreadReplies::maxReplies(Platform::LinkedIn))->toBe(1)
        ->and(ThreadReplies::maxReplies(Platform::LinkedInPage))->toBe(1)
        ->and(ThreadReplies::maxReplies(Platform::X))->toBe(24)
        ->and(ThreadReplies::maxReplies(Platform::Threads))->toBe(24)
        ->and(ThreadReplies::maxReplies(Platform::Telegram))->toBe(0)
        ->and(PostPlatformMetaRules::requiredMetaViolation(Platform::LinkedIn, ['thread_replies' => ['first', 'second']]))
        ->toBe(['thread_replies', trans_choice('posts.form.thread.too_many', 1, ['max' => 1])]);
});

test('a linkedin comment takes no media and its length and empty errors name the comment', function (): void {
    $image = ['id' => 'image', 'type' => 'image', 'mime_type' => 'image/jpeg'];

    expect(ThreadReplies::mediaErrors(Platform::LinkedIn, ['thread_replies' => [['text' => 'Link below', 'media' => [$image]]]], null))
        ->toBe(['thread_replies.0.media' => __('posts.form.warnings.max_files_exceeded', ['max' => 0, 'current' => 1])])
        ->and(PostPlatformMetaRules::requiredMetaViolation(Platform::LinkedIn, ['thread_replies' => [Str::repeat('a', 3001)]]))
        ->toBe(['thread_replies.0', __('posts.form.thread.comment_too_long', ['limit' => 3000, 'over' => 1])])
        ->and(PostPlatformMetaRules::requiredMetaViolation(Platform::X, ['thread_replies' => [Str::repeat('a', 281)]]))
        ->toBe(['thread_replies.0', __('posts.form.thread.reply_too_long', ['limit' => 280, 'over' => 1])])
        ->and(PostPlatformMetaRules::requiredMetaViolation(Platform::LinkedIn, ['thread_replies' => ['  ']]))
        ->toBe(['thread_replies.0', __('posts.form.thread.comment_empty')])
        ->and(PostPlatformMetaRules::requiredMetaViolation(Platform::X, ['thread_replies' => ['  ']]))
        ->toBe(['thread_replies.0', __('posts.form.thread.reply_empty')]);
});

test('a reply publishes as its network post type and takes that type media rules', function (): void {
    $image = ['id' => 'image', 'type' => 'image', 'mime_type' => 'image/jpeg'];

    expect(ThreadReplies::replyContentType(Platform::X))->toBe(ContentType::XPost)
        ->and(ThreadReplies::replyContentType(Platform::Bluesky))->toBe(ContentType::BlueskyPost)
        ->and(ThreadReplies::replyContentType(Platform::Mastodon))->toBe(ContentType::MastodonPost)
        ->and(ThreadReplies::replyContentType(Platform::LinkedIn))->toBe(ContentType::LinkedInComment)
        ->and(ThreadReplies::replyContentType(Platform::LinkedInPage))->toBe(ContentType::LinkedInComment)
        ->and(ThreadReplies::replyContentType(Platform::Threads))->toBe(ContentType::ThreadsPost)
        ->and(ThreadReplies::replyPoll(Platform::Threads)::contentType())->toBe(ContentType::ThreadsPoll)
        ->and(ThreadReplies::replyContentType(Platform::Telegram))->toBeNull()
        ->and(ThreadReplies::fromMeta(['thread_replies' => ['Two', ['text' => 'Three', 'media' => [$image]]]]))->toBe([
            ['text' => 'Two', 'media' => []],
            ['text' => 'Three', 'media' => [$image]],
        ])
        ->and(ThreadReplies::mediaErrors(Platform::X, ['thread_replies' => [['text' => 'Two', 'media' => [$image]]]], null))->toBe([])
        ->and(ThreadReplies::mediaErrors(Platform::X, ['thread_replies' => ['Two', ['text' => 'Three', 'media' => array_fill(0, 5, $image)]]], null))
        ->toBe(['thread_replies.1.media' => __('posts.form.warnings.max_files_exceeded', ['max' => 4, 'current' => 5])]);
});

test('how many replies a network takes comes from its replies setting', function (): void {
    config(['trypost.platforms.bluesky.replies.max' => 3]);

    expect(ThreadReplies::maxReplies(Platform::Bluesky))->toBe(3)
        ->and(ThreadReplies::maxReplies(Platform::Telegram))->toBe(0);
});

test('a post type that stands alone refuses replies with its own message', function (): void {
    config(['trypost.platforms.x.replies.standalone_types' => [ContentType::XPoll->value => 'posts.form.thread.reply_empty']]);

    expect(ThreadReplies::violation(Platform::X, ContentType::XPoll, ['thread_replies' => ['second']]))
        ->toBe(['thread_replies', __('posts.form.thread.reply_empty')])
        ->and(ThreadReplies::violation(Platform::X, ContentType::XPost, ['thread_replies' => ['second']]))->toBeNull()
        ->and(ThreadReplies::violation(Platform::X, ContentType::XPoll, []))->toBeNull();
});

test('an omitted content type still validates replies against the default post type', function (): void {
    config(['trypost.platforms.x.replies.standalone_types' => [ContentType::XPost->value => 'posts.form.thread.reply_empty']]);

    expect(PostPlatformMetaRules::requiredMetaViolation(Platform::X, ['thread_replies' => ['second']]))
        ->toBe(['thread_replies', __('posts.form.thread.reply_empty')]);
});

test('every network that chains replies sets how many it takes, and none sets more than the ceiling', function (Platform $platform): void {
    expect(ThreadReplies::maxReplies($platform) > 0)->toBe(filled(ThreadReplies::replyContentType($platform)))
        ->and(ThreadReplies::maxReplies($platform))->toBeLessThanOrEqual(ThreadReplies::MAX_REPLIES);
})->with(Platform::cases());
