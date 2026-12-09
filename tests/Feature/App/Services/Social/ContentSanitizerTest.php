<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Services\Social\ContentSanitizer;

/**
 * Every platform except X. Derived from the enum so a network added later is covered
 * without anyone remembering to list it here.
 *
 * @return array<string, array<int, Platform>>
 */
function platformsThatKeepLinks(): array
{
    $cases = array_filter(Platform::cases(), fn (Platform $platform): bool => $platform !== Platform::X);

    return array_combine(
        array_map(fn (Platform $platform): string => $platform->value, $cases),
        array_map(fn (Platform $platform): array => [$platform], $cases),
    );
}

test('it strips html tags for plain text platforms', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>Hello <strong>world</strong></p>', Platform::Instagram);
    expect($result)->toBe('Hello world');
});

test('it converts bold to unicode for linkedin', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>Hello <strong>world</strong></p>', Platform::LinkedIn);
    expect($result)->toContain('𝘄𝗼𝗿𝗹𝗱');
});

test('it converts p tags to newlines', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>First paragraph</p><p>Second paragraph</p>', Platform::X);
    expect($result)->toBe("First paragraph\nSecond paragraph");
});

test('it converts br to newlines', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('Line one<br>Line two', Platform::Facebook);
    expect($result)->toBe("Line one\nLine two");
});

test('it decodes html entities', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('Tom &amp; Jerry &lt;3', Platform::X);
    expect($result)->toBe('Tom & Jerry <3');
});

test('it returns plain text unchanged', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('Just plain text', Platform::Instagram);
    expect($result)->toBe('Just plain text');
});

test('it returns an empty string for empty content on every platform', function (Platform $platform) {
    $sanitizer = new ContentSanitizer;

    expect($sanitizer->sanitize('', $platform))->toBe('');
})->with(Platform::cases());

test('it converts list items to dashes', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<ul><li>Item one</li><li>Item two</li></ul>', Platform::Facebook);
    expect($result)->toContain('- Item one');
    expect($result)->toContain('- Item two');
});

test('mastodon gets plain text, because it escapes any html it receives', function (string $content, string $status) {
    $sanitizer = new ContentSanitizer;

    expect($sanitizer->sanitize($content, Platform::Mastodon))->toBe($status)
        ->and($sanitizer->displayText($content, Platform::Mastodon))->toBe($status);
})->with([
    'editor paragraphs' => ['<p>Hello <strong>world</strong> and <em>italic</em></p><p>Second</p>', "Hello world and italic\nSecond"],
    'a link keeps its text' => ['<p>Check <a href="https://example.com">this</a></p>', 'Check this'],
    'script and div tags come off, their text stays' => ['<p>Hello</p><script>alert("xss")</script><div>block</div>', "Hello\nalert(\"xss\")block"],
    'entities are decoded once' => ['<p>Tom &amp;amp; <strong>Jerry</strong></p>', 'Tom &amp; Jerry'],
    'plain text is untouched' => ["Plain #tag https://example.com @user@mastodon.social\nnext line", "Plain #tag https://example.com @user@mastodon.social\nnext line"],
    'line breaks collapse like every network' => ["a\n\n\n\nb", "a\n\nb"],
]);

test('it keeps telegram-allowed html and converts strong/em', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>Hello <strong>world</strong> and <em>you</em></p>', Platform::Telegram);
    expect($result)->toBe('Hello <b>world</b> and <i>you</i>');
});

test('it strips disallowed tags but keeps links for telegram', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<div>see <a href="https://example.com">link</a></div><script>x</script>', Platform::Telegram);
    expect($result)->toBe("see <a href=\"https://example.com\">link</a>\nx");
});

test('it escapes bare ampersands for telegram', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('Tom &amp; Jerry & friends', Platform::Telegram);
    expect($result)->toBe('Tom &amp; Jerry &amp; friends');
});

test('it drops anchors without an href for telegram', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>see <a>bare</a> and <a href="https://x.com">link</a></p>', Platform::Telegram);
    expect($result)->toBe('see bare and <a href="https://x.com">link</a>');
});

test('it preserves @username mentions as plain text for telegram', function () {
    $sanitizer = new ContentSanitizer;
    $result = $sanitizer->sanitize('<p>Hey @durov and @TryPostBot</p>', Platform::Telegram);
    expect($result)->toBe('Hey @durov and @TryPostBot');
});

test('it measures a platform limit against the rendered text, not the markup', function () {
    $sanitizer = new ContentSanitizer;
    $content = implode(' & ', array_fill(0, 900, 'a'));

    expect($sanitizer->displayText($content, Platform::Telegram))->toBe($content)
        ->and(mb_strlen($sanitizer->displayText($content, Platform::Telegram)))
        ->toBeLessThanOrEqual(Platform::Telegram->maxContentLength());
});

test('it does not decode entities twice when the platform already resolved them', function (Platform $platform) {
    $sanitizer = new ContentSanitizer;
    $content = 'Tom &amp;amp; Jerry';

    expect($sanitizer->displayText($content, $platform))
        ->toBe($sanitizer->sanitize($content, $platform));
})->with([
    'x' => [Platform::X],
    'linkedin' => [Platform::LinkedIn],
    'instagram' => [Platform::Instagram],
]);

test('it resolves markup only for the platforms whose sanitized form carries it', function () {
    $sanitizer = new ContentSanitizer;
    $content = 'Tom & Jerry';

    // Telegram escapes the ampersand for parse_mode=HTML; the reader still sees one.
    expect($sanitizer->sanitize($content, Platform::Telegram))->toContain('&amp;')
        ->and($sanitizer->displayText($content, Platform::Telegram))->toBe($content);
});

test('a less-than sign typed as text is published, not read as a tag', function (Platform $platform) {
    expect(app(ContentSanitizer::class)->displayText("I <3 TryPost\nprice < 10 and > 5", $platform))
        ->toBe("I <3 TryPost\nprice < 10 and > 5");
})->with([Platform::X, Platform::LinkedIn, Platform::Instagram, Platform::Mastodon, Platform::Telegram]);

test('telegram receives a typed less-than sign escaped for its html parser', function () {
    expect(app(ContentSanitizer::class)->sanitize('I <3 TryPost & co', Platform::Telegram))->toBe('I &lt;3 TryPost &amp; co');
});

test('content written by the former rich editor still loses its tags', function () {
    expect(app(ContentSanitizer::class)->sanitize('<p>Hello <strong>world</strong> &lt;3</p><p>Bye</p>', Platform::X))->toBe("Hello world <3\nBye");
});

test('containsXLink sees a scheme, a www. prefix or a bare host on a delegated TLD', function (string $text, bool $expected) {
    expect((new ContentSanitizer)->containsXLink($text))->toBe($expected);
})->with([
    'scheme' => ['Read https://example.invalidtld/post', true],
    'www prefix' => ['Visit www.example.invalidtld today', true],
    'bare host on a TLD' => ['Read acme.com now', true],
    'bare host on no TLD' => ['Built with Node.js', false],
    'email address' => ['Write to team@acme.com', false],
    'no link at all' => ['Just words here', false],
]);

test('x content keeps its links as written', function (string $content) {
    expect(app(ContentSanitizer::class)->sanitize($content, Platform::X))->toBe($content);
})->with([
    'url with a path' => ['See https://blog.acme.com/a now'],
    'bare host' => ['Check acme.com today'],
    'www host' => ['See www.acme.com'],
    'email address' => ['Email contact@acme.com.br today'],
    'text that only looks like a link' => ['We run Node.js 3.5 here, e.g. in the final file.pdf.'],
    'unknown tld' => ['See intranet.acme.internal here'],
    'catastrophic backtracking' => [str_repeat('a.a', 5000)],
]);

test('x content with a link is still counted at its written length', function () {
    expect(app(ContentSanitizer::class)->displayText('acme.com', Platform::X))->toBe('acme.com');
});

test('containsXLink sees a link in the text X receives', function () {
    $sanitizer = app(ContentSanitizer::class);

    expect($sanitizer->containsXLink($sanitizer->sanitize('Read https://acme.com/post', Platform::X)))->toBeTrue()
        ->and($sanitizer->containsXLink('Read acme.com'))->toBeTrue()
        ->and($sanitizer->containsXLink('Node.js rocks'))->toBeFalse();
});

test('every platform keeps its links as written', function (Platform $platform) {
    expect(app(ContentSanitizer::class)->sanitize('Check https://blog.acme.com.br/a?b=c and acme.com', $platform))
        ->toContain('https://blog.acme.com.br/a?b=c')
        ->toContain('acme.com');
})->with(platformsThatKeepLinks());
