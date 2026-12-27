<?php

declare(strict_types=1);

namespace App\Support\Inbox;

/**
 * Graph API cursor paging: a page without a `paging.next` link is the last.
 *
 * @see https://developers.facebook.com/docs/graph-api/results
 */
class GraphPage
{
    /**
     * @param  array<string, mixed>  $page
     */
    public static function after(array $page): ?string
    {
        if (blank(data_get($page, 'paging.next'))) {
            return null;
        }

        $after = data_get($page, 'paging.cursors.after');

        if (blank($after)) {
            return null;
        }

        return (string) $after;
    }

    /**
     * The next page only while every item of this one was still new: a
     * newest-first read stops at the first item it already had.
     *
     * @param  array<string, mixed>  $page
     */
    public static function afterWhileFresh(array $page, int $freshCount): ?string
    {
        $listed = (array) data_get($page, 'data', []);

        if (blank($listed) || $freshCount !== collect($listed)->count()) {
            return null;
        }

        return self::after($page);
    }
}
