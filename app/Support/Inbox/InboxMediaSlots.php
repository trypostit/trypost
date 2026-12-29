<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use App\Enums\Inbox\DirectMessageContent;
use App\Enums\Media\Type as MediaType;
use App\Models\InboxMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

/**
 * The places an inbox row shows a file (an avatar, a media item's file or
 * thumbnail, a direct message's shared content). A row stores only paths on our disk
 * there; a slot is a dotted path into the row's attributes
 * (`media.0.path`). A network link waits in `media_storage.pending` (slot with
 * dots written as colons -> link) until the file is copied, and
 * `media_storage.stored` maps each handled slot to the medias row that holds
 * its copy, or to `unstored` once the file could not be copied (the slot
 * then stays empty).
 */
final class InboxMediaSlots
{
    public const string STORAGE = 'media_storage';

    public const string MARKERS_KEY = 'stored';

    public const string PENDING_KEY = 'pending';

    public const string MARKER_UNSTORED = 'unstored';

    private const array WEB_SCHEMES = ['http', 'https'];

    /**
     * A decoded network payload may hold anything where a link is expected.
     */
    public static function isNetworkHosted(mixed $url): bool
    {
        if (! is_string($url) || blank($url)) {
            return false;
        }

        $uri = Uri::of($url);

        if (! collect(self::WEB_SCHEMES)->containsStrict(Str::lower((string) $uri->scheme())) || blank($uri->host())) {
            return false;
        }

        return blank(self::ownPath($url));
    }

    public static function publicUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return Storage::url($path);
    }

    private static function storedPath(mixed $item, string $key): ?string
    {
        $path = data_get($item, $key);

        return is_string($path) ? $path : null;
    }

    /**
     * Stored media items as the client reads them; an item whose file is not
     * on our disk is left out.
     *
     * @param  array<int, mixed>|null  $items
     * @return list<array{type: mixed, url: string, thumbnail_url: ?string}>
     */
    public static function itemUrls(?array $items): array
    {
        return collect($items ?? [])
            ->filter(fn (mixed $item): bool => filled(data_get($item, 'path')))
            ->map(fn (mixed $item): array => [
                'type' => data_get($item, 'type'),
                'url' => (string) self::publicUrl(self::storedPath($item, 'path')),
                'thumbnail_url' => self::publicUrl(self::storedPath($item, 'thumbnail_path')),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array<string, mixed>|null
     */
    public static function contentUrls(?array $content): ?array
    {
        if (blank($content)) {
            return null;
        }

        $files = Arr::where([
            'url' => self::publicUrl(self::storedPath($content, 'path')),
            'thumbnail_url' => self::publicUrl(self::storedPath($content, 'thumbnail_path')),
        ], fn (?string $url): bool => filled($url));

        return [...collect($content)->except(['path', 'thumbnail_path', 'thumbnail_url'])->all(), ...$files];
    }

    /**
     * Turns the links a network read brings into stored values: a file
     * already on our disk keeps its path, a network link leaves its slot
     * empty and waits in `media_storage.pending`.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function fromNetwork(array $values): array
    {
        $pending = [];
        $toPath = function (string $slot, mixed $url) use (&$pending): ?string {
            if (! is_string($url) || blank($url)) {
                return null;
            }

            if (self::isNetworkHosted($url)) {
                $pending[self::markerKey($slot)] = $url;

                return null;
            }

            return self::ownPath($url);
        };

        foreach (['author_avatar', 'participant_avatar'] as $avatar) {
            if (Arr::exists($values, "{$avatar}_url")) {
                $values["{$avatar}_path"] = $toPath("{$avatar}_path", data_get($values, "{$avatar}_url"));
                Arr::forget($values, "{$avatar}_url");
            }
        }

        foreach (['media', 'subject_media'] as $key) {
            if (is_array(data_get($values, $key))) {
                $values[$key] = collect($values[$key])
                    ->map(fn (mixed $item, int|string $index): array => Arr::where([
                        'type' => data_get($item, 'type'),
                        'path' => $toPath("{$key}.{$index}.path", data_get($item, 'url')),
                        'thumbnail_path' => $toPath("{$key}.{$index}.thumbnail_path", data_get($item, 'thumbnail_url')),
                    ], fn (mixed $value): bool => filled($value)))
                    ->all();
            }
        }

        $content = data_get($values, 'content');

        if (is_array($content)) {
            $isLink = data_get($content, 'type') === DirectMessageContent::SharedPost->value;
            $values['content'] = Arr::where([
                ...collect($content)->except(self::contentLinkKeys($isLink))->all(),
                'path' => $isLink ? null : $toPath('content.path', data_get($content, 'url')),
                'thumbnail_path' => $toPath('content.thumbnail_path', data_get($content, 'thumbnail_url')),
            ], fn (mixed $value): bool => filled($value));
        }

        if (filled($pending)) {
            $values[self::STORAGE] = [...(array) data_get($values, self::STORAGE, []), self::PENDING_KEY => $pending];
        }

        return $values;
    }

    /**
     * A shared post keeps its `url`: it links to the post, not to a file.
     *
     * @return list<string>
     */
    private static function contentLinkKeys(bool $isLink): array
    {
        if ($isLink) {
            return ['thumbnail_url'];
        }

        return ['thumbnail_url', 'url'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function source(HoldsInboxMedia $model): array
    {
        return $model->inboxMediaSource();
    }

    /**
     * The network links still waiting for a copy, keyed by slot. A
     * conversation linked to a post shows the post's own media, so its
     * subject media is never copied.
     *
     * @return array<string, string>
     */
    public static function pendingLinks(HoldsInboxMedia $model): array
    {
        $source = self::source($model);
        $links = (array) data_get($source, self::STORAGE.'.'.self::PENDING_KEY, []);

        return collect($model->inboxMediaSlots($source))
            ->reject(fn (string $slot): bool => filled(self::markerOf($source, $slot)))
            ->mapWithKeys(fn (string $slot): array => [$slot => data_get($links, self::markerKey($slot))])
            ->filter(fn (mixed $url): bool => self::isNetworkHosted($url))
            ->all();
    }

    /**
     * Whether a message's media or content is still being copied to our
     * storage: until then it has nothing to show, which is not a message the
     * network failed to deliver.
     */
    public static function hasPendingContent(InboxMessage $message): bool
    {
        return collect(self::pendingLinks($message))
            ->keys()
            ->contains(fn (string $slot): bool => Str::startsWith($slot, ['media.', 'content.']));
    }

    /**
     * @return list<MediaType>
     */
    public static function allowedTypes(HoldsInboxMedia $model, string $slot): array
    {
        if (Str::startsWith($slot, 'content.')) {
            return MediaType::cases();
        }

        if (Str::endsWith($slot, ['avatar_path', '.thumbnail_path'])) {
            return [MediaType::Image];
        }

        $type = MediaType::tryFrom((string) data_get(self::source($model), self::parentSlot($slot).'.type'));

        if ($type instanceof MediaType) {
            return [$type];
        }

        return [MediaType::Image, MediaType::Video];
    }

    /**
     * @param  array<string, mixed>  $source
     */
    public static function markerOf(array $source, string $slot): ?string
    {
        $marker = data_get($source, self::STORAGE.'.'.self::MARKERS_KEY.'.'.self::markerKey($slot));

        return is_string($marker) ? $marker : null;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    public static function pendingLinkOf(array $source, string $slot): ?string
    {
        $link = data_get($source, self::STORAGE.'.'.self::PENDING_KEY.'.'.self::markerKey($slot));

        return is_string($link) ? $link : null;
    }

    /**
     * Records how a slot was handled and drops its pending link.
     *
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public static function withMarker(array $source, string $slot, string $marker): array
    {
        $storage = (array) data_get($source, self::STORAGE, []);
        $markers = [...(array) data_get($storage, self::MARKERS_KEY, []), self::markerKey($slot) => $marker];
        $pending = collect((array) data_get($storage, self::PENDING_KEY, []))->except(self::markerKey($slot))->all();
        $source[self::STORAGE] = self::storage($markers, $pending);

        return $source;
    }

    /**
     * A later read of a row brings the network's links again, freshly
     * signed. A handled slot keeps what it shows (the copy, or nothing once
     * the file could not be copied) while the read still has the same item;
     * anything else replaces it and drops its marker. Links still waiting
     * from an earlier read stay until a newer one replaces them.
     *
     * @param  array<string, mixed>  $values  stored values, from fromNetwork()
     * @return array<string, mixed>
     */
    public static function keepStored(HoldsInboxMedia $model, array $values): array
    {
        $stored = self::source($model);
        $incoming = collect($values)->intersectByKeys($stored);
        $incomingKeys = $incoming->keys()->all();
        $final = [...$stored, ...$incoming->all()];
        $markers = (array) data_get($stored, self::STORAGE.'.'.self::MARKERS_KEY, []);
        $pending = [...(array) data_get($stored, self::STORAGE.'.'.self::PENDING_KEY, []), ...(array) data_get($values, self::STORAGE.'.'.self::PENDING_KEY, [])];
        $kept = [];

        foreach ($markers as $key => $marker) {
            $slot = Str::replace(':', '.', (string) $key);
            $storedValue = data_get($stored, $slot);

            if (! self::sameItem($stored, $final, $slot)) {
                continue;
            }

            if (data_get($final, $slot) !== $storedValue) {
                if (filled(data_get($final, $slot)) || ! Arr::exists($pending, $key)) {
                    continue;
                }

                data_set($final, $slot, $storedValue);
            }

            $kept[$key] = $marker;
            Arr::forget($pending, $key);
        }

        $slots = collect($model->inboxMediaSlots($final))->map(fn (string $slot): string => self::markerKey($slot))->all();
        $pending = Arr::only($pending, $slots);

        $final[self::STORAGE] = self::storage($kept, $pending);

        return [...$values, ...Arr::only($final, [...$incomingKeys, self::STORAGE])];
    }

    /**
     * The copies a row holds that the values written over it no longer keep.
     *
     * @param  array<string, mixed>  $values  from keepStored()
     * @return list<string>
     */
    public static function releasedCopies(HoldsInboxMedia $model, array $values): array
    {
        if (! Arr::exists($values, self::STORAGE)) {
            return [];
        }

        $kept = collect((array) data_get($values, self::STORAGE.'.'.self::MARKERS_KEY, []));

        return collect((array) data_get(self::source($model), self::STORAGE.'.'.self::MARKERS_KEY, []))
            ->filter(fn (mixed $marker): bool => is_string($marker) && $marker !== self::MARKER_UNSTORED && ! $kept->containsStrict($marker))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $markers
     * @param  array<string, string>  $pending
     * @return array{stored?: array<string, string>, pending?: array<string, string>}|null
     */
    private static function storage(array $markers, array $pending): ?array
    {
        $storage = Arr::where([self::MARKERS_KEY => $markers, self::PENDING_KEY => $pending], fn (array $slots): bool => filled($slots));

        if (blank($storage)) {
            return null;
        }

        return $storage;
    }

    private static function ownPath(string $url): ?string
    {
        $storageUrl = Str::rtrim(Storage::url(''), '/');

        if (blank($storageUrl)) {
            return null;
        }

        if (! Str::startsWith($url, "{$storageUrl}/")) {
            return null;
        }

        return Str::after($url, "{$storageUrl}/");
    }

    /**
     * @param  array<string, mixed>  $source
     * @return list<string>
     */
    public static function itemSlots(array $source, string $key): array
    {
        return collect((array) data_get($source, $key, []))
            ->keys()
            ->flatMap(fn (int|string $index): array => ["{$key}.{$index}.path", "{$key}.{$index}.thumbnail_path"])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $final
     */
    private static function sameItem(array $stored, array $final, string $slot): bool
    {
        $parent = self::parentSlot($slot);

        if (blank($parent)) {
            return true;
        }

        return data_get($stored, "{$parent}.type") === data_get($final, "{$parent}.type");
    }

    private static function parentSlot(string $slot): string
    {
        return Str::contains($slot, '.') ? Str::beforeLast($slot, '.') : '';
    }

    private static function markerKey(string $slot): string
    {
        return Str::replace('.', ':', $slot);
    }
}
