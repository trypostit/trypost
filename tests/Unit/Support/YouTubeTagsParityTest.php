<?php

declare(strict_types=1);

use App\Support\YouTubeMetadata;

test('the editor and publisher count YouTube tags before filtering and reject the same keywords', function () {
    $prefix = [str_repeat('a', 100), str_repeat('é', 100), str_repeat('🎬', 100), str_repeat('日', 100)];
    $cases = [
        [[], 0, null],
        [['AI agents', 'MCP'], 15, null],
        [["\u{200B}AI  tools🎬\u{E0020}\t"], 12, null],
        [['one two three', '四', '🌎'], 19, null],
        [[...$prefix, str_repeat('z', 96)], 500, null],
        [[...$prefix, str_repeat('z', 96)."\u{200B}"], 500, null],
        [[...$prefix, str_repeat('z', 97)], 501, 'posts.form.youtube.tags_max'],
        [[...$prefix, str_repeat('a', 100)], 504, 'posts.form.youtube.tags_max'],
        [[str_repeat('é', 101)], 101, 'posts.form.youtube.tag_max'],
        [['a'], 1, 'posts.form.youtube.tag_short'],
        [[' é '], 1, 'posts.form.youtube.tag_short'],
        [['ÿ'], 1, 'posts.form.youtube.tag_short'],
        [['Ā'], 1, null],
        [['MCP', 'MCP'], 7, 'posts.form.youtube.tags_duplicate'],
        [['MCP', "MCP\u{200B}"], 7, 'posts.form.youtube.tags_duplicate'],
        [['AI', 'ai'], 5, 'posts.form.youtube.tags_duplicate'],
        [['   '], 0, 'posts.form.youtube.tags_invalid'],
        [["AI\nMCP"], 6, 'posts.form.youtube.tags_invalid'],
        [["AI\0MCP"], 6, 'posts.form.youtube.tags_invalid'],
    ];

    $tags = array_column($cases, 0);
    $calls = array_map(fn (array $list): array => [$list], $tags);
    $lengths = array_column($cases, 1);
    $issues = array_column($cases, 2);

    expect(array_map(YouTubeMetadata::tagsLength(...), $tags))->toBe($lengths);
    expect(array_map(YouTubeMetadata::tagsIssue(...), $tags))->toBe($issues);
    expect(callTypeScript('lib/app/youtubeMetadata', 'youtubeTagsLength', $calls))->toBe($lengths);
    expect(callTypeScript('lib/app/youtubeMetadata', 'getYouTubeTagsIssue', $calls))->toBe($issues);
});
