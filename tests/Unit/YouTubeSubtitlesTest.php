<?php

declare(strict_types=1);

use App\Support\Social\YouTubeSubtitles;

test('a subtitle file with timing is accepted', function (string $content) {
    expect(YouTubeSubtitles::violation($content))->toBeNull();
})->with([
    'srt' => ["1\n00:00:00,300 --> 00:00:01,500\nHello"],
    'srt with windows line ends and a byte order mark' => ["\u{FEFF}1\r\n00:00:00,300 --> 00:00:01,500\r\nمرحبا\r\n"],
    'vtt' => ["WEBVTT\n\n00:00:00.300 --> 00:00:01.500 align:start\nHello"],
    'vtt without hours' => ["WEBVTT\n\n00:00.300 --> 00:01.500\nHello"],
]);

test('a file youtube cannot use as subtitles is refused with what to fix', function (mixed $content, string $key) {
    expect(YouTubeSubtitles::violation($content))->toBe($key);
})->with([
    'plain text' => ['Hello there', 'posts.form.youtube.subtitles_invalid'],
    'an arrow without times' => ['this --> that', 'posts.form.youtube.subtitles_invalid'],
    'not text' => [['00:00:00,300 --> 00:00:01,500'], 'posts.form.youtube.subtitles_invalid'],
    'another encoding' => ["1\n00:00:00,300 --> 00:00:01,500\n\xE3\xD1", 'posts.form.youtube.subtitles_invalid'],
    'too big' => ["1\n00:00:00,300 --> 00:00:01,500\n".str_repeat('a', YouTubeSubtitles::MAX_BYTES), 'posts.form.youtube.subtitles_max'],
]);
