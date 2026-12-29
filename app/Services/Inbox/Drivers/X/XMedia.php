<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use App\Dto\Inbox\IncomingMedia;
use Illuminate\Support\Collection;

final class XMedia
{
    /**
     * @param  array<string, mixed>  $attached  a tweet or a direct message event
     * @param  Collection<string, array<string, mixed>>  $media
     * @return list<IncomingMedia>
     */
    public static function items(array $attached, Collection $media): array
    {
        return collect((array) data_get($attached, 'attachments.media_keys', []))
            ->map(fn (mixed $key): mixed => $media->get((string) $key))
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(fn (array $item): ?IncomingMedia => self::item($item))
            ->filter()
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $item */
    private static function item(array $item): ?IncomingMedia
    {
        if (data_get($item, 'type') === 'photo' && filled(data_get($item, 'url'))) {
            return IncomingMedia::image((string) data_get($item, 'url'));
        }

        $preview = data_get($item, 'preview_image_url');

        if (blank($preview)) {
            return null;
        }

        return IncomingMedia::image((string) $preview);
    }
}
