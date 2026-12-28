<?php

declare(strict_types=1);

namespace App\Support\Social;

use Illuminate\Support\Str;

final class MastodonStatusText
{
    /**
     * PHP's own `trim()` set: Str::trim without a list also strips Unicode
     * spaces, such as a decoded `&nbsp;` a status starts or ends with.
     */
    private const TRIMMED_WHITESPACE = " \n\r\t\v\0";

    public static function withLineBreaks(string $html): string
    {
        $text = Str::replaceMatches(['/<br\s*\/?>/i', '/<\/p>\s*<p>/i'], ["\n", "\n\n"], $html) ?? $html;

        return self::withoutLineBreaks($text);
    }

    public static function withoutLineBreaks(string $html): string
    {
        $text = html_entity_decode(Str::of($html)->stripTags()->toString(), ENT_QUOTES | ENT_HTML5);

        return Str::trim($text, self::TRIMMED_WHITESPACE);
    }
}
