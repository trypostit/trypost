<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\MediaItem;
use App\Enums\Media\Type as MediaType;
use App\Models\InboxConversation;
use App\Models\Post;
use App\Services\Social\ContentSanitizer;
use Carbon\CarbonInterface;

final readonly class InboxSubject
{
    /**
     * @param  list<array<string, mixed>>  $media
     */
    public function __construct(
        public ?string $text,
        public array $media,
        public ?string $url,
        public ?CarbonInterface $publishedAt,
    ) {}

    public static function fromPost(Post $post): self
    {
        return new self(
            text: app(ContentSanitizer::class)->plainText((string) $post->content),
            media: $post->media_items
                ->filter(fn (MediaItem $item): bool => $item->isImage())
                ->map(fn (MediaItem $item): array => ['type' => MediaType::Image->value, 'path' => $item->path])
                ->values()
                ->all(),
            url: $post->platform_url,
            publishedAt: $post->published_at,
        );
    }

    public static function fromConversation(InboxConversation $conversation): self
    {
        return new self(
            text: $conversation->subject_text,
            media: collect($conversation->subject_media)->values()->all(),
            url: $conversation->subject_url,
            publishedAt: $conversation->subject_published_at,
        );
    }
}
