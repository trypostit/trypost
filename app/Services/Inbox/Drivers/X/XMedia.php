<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use Illuminate\Support\Collection;

final class XMedia
{
    /**
     * @param  array<string, mixed>  $attached  a tweet or a direct message event
     * @param  Collection<string, array<string, mixed>>  $media
     * @return list<array{type: string, url: string}>
     */
    public static function items(array $attached, Collection $media): array
    {
        return collect((array) data_get($attached, 'attachments.media_keys', []))
            ->map(fn (mixed $key): mixed => $media->get((string) $key))
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(fn (array $item): ?array => self::item($item))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{type: string, url: string}|null
     */
    private static function item(array $item): ?array
    {
        if (data_get($item, 'type') === 'photo' && filled(data_get($item, 'url'))) {
            return ['type' => 'image', 'url' => (string) data_get($item, 'url')];
        }

        $preview = data_get($item, 'preview_image_url');

        if (blank($preview)) {
            return null;
        }

        return ['type' => 'image', 'url' => (string) $preview];
    }
}
