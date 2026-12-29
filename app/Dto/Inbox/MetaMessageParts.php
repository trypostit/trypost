<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Illuminate\Support\Arr;

/**
 * What a Meta direct message carries besides its text: media shown in the
 * bubble, other content (`content`) and the reactions it received
 * (`reactions`: null when the read did not ask for them, an empty list when
 * nobody reacts).
 */
final readonly class MetaMessageParts
{
    /**
     * @param  list<IncomingMedia>  $media
     * @param  array<string, string>|null  $content
     * @param  list<array{emoji: string, user_id: string}>|null  $reactions
     */
    public function __construct(
        public array $media = [],
        public ?array $content = null,
        public ?array $reactions = null,
    ) {}

    public function isEmpty(?string $text): bool
    {
        return blank($text) && blank($this->media) && blank($this->content);
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return Arr::whereNotNull(['content' => $this->content, 'reactions' => $this->reactions]);
    }
}
