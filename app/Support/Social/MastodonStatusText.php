<?php

declare(strict_types=1);

namespace App\Support\Social;

use Dom\HTMLDocument;
use Dom\HTMLElement;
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
        $body = self::body($html);

        foreach ($body->querySelectorAll('br') as $lineBreak) {
            $lineBreak->replaceWith("\n");
        }

        $paragraphs = collect($body->querySelectorAll('p'))->map(fn (HTMLElement $paragraph): string => $paragraph->textContent);

        if ($paragraphs->isEmpty()) {
            return self::trimmed($body->textContent);
        }

        return self::trimmed($paragraphs->implode("\n\n"));
    }

    public static function withoutLineBreaks(string $html): string
    {
        return self::trimmed(self::body($html)->textContent);
    }

    private static function body(string $html): HTMLElement
    {
        return HTMLDocument::createFromString("<body>{$html}", LIBXML_NOERROR)->body;
    }

    private static function trimmed(string $text): string
    {
        return Str::trim($text, self::TRIMMED_WHITESPACE);
    }
}
