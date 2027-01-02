<?php

declare(strict_types=1);

test('a message body links each http(s) address on its own, without the punctuation that ends the sentence', function (): void {
    $parts = callTypeScript('lib/app/inbox/links', 'textParts', [
        ['see https://a.test/x.'],
        ['(https://a.test)'],
        ['a https://a.test/one, b http://b.test/two?!'],
        ['ftp://files.test and javascript:alert(1)'],
        ['HTTPS://A.test/X and Http://b.test'],
        ['no links here'],
        [''],
    ]);

    expect($parts)->toBe([
        [['text' => 'see '], ['text' => 'https://a.test/x', 'href' => 'https://a.test/x'], ['text' => '.']],
        [['text' => '('], ['text' => 'https://a.test', 'href' => 'https://a.test'], ['text' => ')']],
        [
            ['text' => 'a '],
            ['text' => 'https://a.test/one', 'href' => 'https://a.test/one'],
            ['text' => ', b '],
            ['text' => 'http://b.test/two', 'href' => 'http://b.test/two'],
            ['text' => '?!'],
        ],
        [['text' => 'ftp://files.test and javascript:alert(1)']],
        [
            ['text' => 'HTTPS://A.test/X', 'href' => 'HTTPS://A.test/X'],
            ['text' => ' and '],
            ['text' => 'Http://b.test', 'href' => 'Http://b.test'],
        ],
        [['text' => 'no links here']],
        [],
    ]);
});
