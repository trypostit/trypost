<?php

declare(strict_types=1);

namespace App\Dto\Post;

use App\Dto\MediaItem;
use Illuminate\Support\Collection;

final readonly class ThreadReplyToPublish
{
    /**
     * @param  Collection<int, MediaItem>  $media
     * @param  array<string, mixed>|null  $poll
     */
    public function __construct(
        public string $text,
        public Collection $media,
        public ?array $poll,
        public string $hash,
    ) {}
}
