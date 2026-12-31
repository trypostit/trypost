<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\User\Locale;
use App\Enums\YouTube\Category;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class YouTubeMetadata
{
    public const int TITLE_MAX_LENGTH = 100;

    public const int TAGS_MAX_LENGTH = 500;

    public const int TAG_MAX_LENGTH = 100;

    /** @return list<array{value: string, label: string}> */
    public static function languageOptions(): array
    {
        return Arr::map(Locale::cases(), fn (Locale $locale): array => [
            'value' => $locale->bcp47(),
            'label' => $locale->label(),
        ]);
    }

    /** @return list<string> */
    public static function languageCodes(): array
    {
        return Arr::pluck(self::languageOptions(), 'value');
    }

    /**
     * @param  array<array-key, mixed>  $tags
     * @return array<array-key, mixed>
     */
    public static function trimTags(array $tags): array
    {
        foreach ($tags as $index => $tag) {
            if (is_string($tag)) {
                $tags[$index] = Str::trim($tag);
            }
        }

        return $tags;
    }

    /** @param  list<string>  $tags */
    public static function tagsLength(array $tags): int
    {
        $length = max(0, count($tags) - 1);

        foreach (self::trimTags($tags) as $tag) {
            $length += mb_strlen($tag);

            if (str_contains($tag, ' ')) {
                $length += 2;
            }
        }

        return $length;
    }

    /** @param  array<array-key, mixed>  $tags */
    public static function tagsIssue(array $tags): ?string
    {
        if (! Arr::isList($tags)) {
            return 'posts.form.youtube.tags_invalid';
        }

        $tags = self::trimTags($tags);

        foreach ($tags as $tag) {
            if (! is_string($tag) || blank($tag) || ! mb_check_encoding($tag, 'UTF-8') || Str::contains($tag, ["\r", "\n", "\0"])) {
                return 'posts.form.youtube.tags_invalid';
            }
        }

        // YouTube checks the entire list before silently dropping individual keywords.
        if (self::tagsLength($tags) > self::TAGS_MAX_LENGTH) {
            return 'posts.form.youtube.tags_max';
        }

        $seen = [];

        foreach ($tags as $tag) {
            $length = mb_strlen($tag);

            if ($length > self::TAG_MAX_LENGTH) {
                return 'posts.form.youtube.tag_max';
            }

            if ($length === 1 && mb_ord($tag) <= 255) {
                return 'posts.form.youtube.tag_short';
            }

            $key = Str::lower($tag);

            if (Arr::exists($seen, $key)) {
                return 'posts.form.youtube.tags_duplicate';
            }

            $seen[$key] = true;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @param  string  $content  the post text after ContentSanitizer, as publishers and previews pass it
     */
    public static function title(?array $meta, string $content): string
    {
        $title = data_get($meta, 'title');

        if (is_string($title) && filled(Str::trim($title))) {
            return Str::trim($title);
        }

        $firstLine = collect(explode("\n", $content))
            ->map(fn (string $line): string => Str::trim(str_replace(['<', '>'], '', $line)))
            ->first(fn (string $line): bool => $line !== '', '');

        return mb_substr($firstLine, 0, self::TITLE_MAX_LENGTH);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public static function categoryId(?array $meta): string
    {
        return (Category::tryFrom((string) data_get($meta, 'category_id')) ?? Category::DEFAULT)->value;
    }

    /**
     * YouTube rejects an upload without a title (`invalidTitle`), so a post with
     * neither a title nor any text cannot publish there.
     *
     * @param  array<string, mixed>|null  $meta
     * @param  string  $content  the post text after ContentSanitizer
     * @return array{0: string, 1: string}|null
     */
    public static function missingTitleViolation(?array $meta, string $content): ?array
    {
        return self::title($meta, $content) === '' ? ['title', __('posts.form.youtube.title_required')] : null;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @return array{0: string, 1: string}|null
     */
    public static function violation(?array $meta): ?array
    {
        $title = data_get($meta, 'title');

        if (is_string($title) && (str_contains($title, '<') || str_contains($title, '>'))) {
            return ['title', __('posts.form.youtube.title_invalid')];
        }

        $tags = data_get($meta, 'tags', []);
        $issue = is_array($tags) ? self::tagsIssue($tags) : 'posts.form.youtube.tags_invalid';

        if (filled($issue)) {
            return ['tags', __($issue)];
        }

        $language = data_get($meta, 'default_language');

        if ($language !== null && ! in_array($language, self::languageCodes(), true)) {
            return ['default_language', __('posts.form.youtube.language_invalid')];
        }

        return null;
    }
}
