<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

test('a message text links its http urls, leaving out the sentence punctuation and a parenthesis the url never opened', function () {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('node is unavailable');
    }

    $cases = [
        'Paulo replied to a post. View post(https://www.facebook.com/changelogfy/posts/pfbid02K)' => [
            ['text' => 'Paulo replied to a post. View post(', 'href' => null],
            ['text' => 'https://www.facebook.com/changelogfy/posts/pfbid02K', 'href' => 'https://www.facebook.com/changelogfy/posts/pfbid02K'],
            ['text' => ')', 'href' => null],
        ],
        'See https://trypost.it, then http://example.com/a?b=1.' => [
            ['text' => 'See ', 'href' => null],
            ['text' => 'https://trypost.it', 'href' => 'https://trypost.it'],
            ['text' => ', then ', 'href' => null],
            ['text' => 'http://example.com/a?b=1', 'href' => 'http://example.com/a?b=1'],
            ['text' => '.', 'href' => null],
        ],
        'https://en.wikipedia.org/wiki/Lisp_(programming_language)' => [
            ['text' => 'https://en.wikipedia.org/wiki/Lisp_(programming_language)', 'href' => 'https://en.wikipedia.org/wiki/Lisp_(programming_language)'],
        ],
        "Line one\nwww.trypost.it and javascript:alert(1)" => [
            ['text' => "Line one\nwww.trypost.it and javascript:alert(1)", 'href' => null],
        ],
        'https://' => [
            ['text' => 'https://', 'href' => null],
        ],
        '' => [],
    ];

    $process = (new Process([
        $node,
        base_path('tests/fixtures/text-links-harness.ts'),
        resource_path('js/lib/app/textLinks.ts'),
        ...array_map('strval', array_keys($cases)),
    ]))->mustRun();

    expect(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe(array_values($cases));
});
