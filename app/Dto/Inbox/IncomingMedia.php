<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Enums\Media\Type as MediaType;

final readonly class IncomingMedia
{
    public function __construct(
        public MediaType $type,
        public string $url,
        public ?string $thumbnailUrl,
    ) {}

    public static function image(string $url): self
    {
        return new self(MediaType::Image, $url, null);
    }

    /** @return list<self> */
    public static function imageIfFilled(?string $url): array
    {
        if (blank($url)) {
            return [];
        }

        return [self::image($url)];
    }

    public function previewUrl(): string
    {
        return $this->thumbnailUrl ?? $this->url;
    }

    /** @return array{type: string, url: string, thumbnail_url: string|null} */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'url' => $this->url,
            'thumbnail_url' => $this->thumbnailUrl,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            type: MediaType::from((string) data_get($data, 'type')),
            url: (string) data_get($data, 'url'),
            thumbnailUrl: data_get($data, 'thumbnail_url'),
        );
    }

    /**
     * @param  list<self>  $media
     * @return list<array{type: string, url: string, thumbnail_url: string|null}>
     */
    public static function listToArray(array $media): array
    {
        return collect($media)->map(fn (self $item): array => $item->toArray())->values()->all();
    }

    /**
     * @param  array<int, mixed>  $data
     * @return list<self>
     */
    public static function listFromArray(array $data): array
    {
        return collect($data)->map(fn (array $item): self => self::fromArray($item))->values()->all();
    }
}
