<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * Instagram's mentions edge answers a caption mention by its media and a
 * comment mention by its media and comment; a photo tag takes no reply.
 */
final readonly class InstagramReplyTarget implements ReplyTarget
{
    private function __construct(public string $mediaId, public ?string $commentId, public bool $tagged) {}

    public static function caption(string $mediaId): self
    {
        return new self($mediaId, null, false);
    }

    public static function comment(string $mediaId, string $commentId): self
    {
        return new self($mediaId, $commentId, false);
    }

    public static function tagged(string $mediaId): self
    {
        return new self($mediaId, null, true);
    }

    public function network(): ReplyTargetNetwork
    {
        return ReplyTargetNetwork::Instagram;
    }

    /** @return array{network: string, media_id: string, comment_id: ?string, tagged: bool} */
    public function toArray(): array
    {
        return ['network' => $this->network()->value, 'media_id' => $this->mediaId, 'comment_id' => $this->commentId, 'tagged' => $this->tagged];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) data_get($data, 'media_id'),
            transform(data_get($data, 'comment_id'), fn (mixed $id): string => (string) $id),
            (bool) data_get($data, 'tagged', false),
        );
    }
}
