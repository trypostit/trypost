<?php

declare(strict_types=1);

use App\Support\Social\MastodonStatusText;

test('a status keeps its line and paragraph breaks as text', function (): void {
    expect(MastodonStatusText::withLineBreaks('<p>Hello <a href="#">@ana</a><br>Fish &amp; chips</p><p>Bye</p>'))
        ->toBe("Hello @ana\nFish & chips\n\nBye");
});

test('a status read without its line breaks runs its paragraphs together', function (): void {
    expect(MastodonStatusText::withoutLineBreaks('<p>Hello<br>there</p><p>&quot;Bye&quot;</p>'))
        ->toBe('Hellothere"Bye"');
});

test('only ASCII whitespace is trimmed, never a no-break space the status holds', function (): void {
    expect(MastodonStatusText::withoutLineBreaks("  <p>&nbsp;Hi&nbsp;</p>\n"))->toBe("\u{00A0}Hi\u{00A0}")
        ->and(MastodonStatusText::withLineBreaks("<p>Hi</p>\n"))->toBe('Hi');
});
