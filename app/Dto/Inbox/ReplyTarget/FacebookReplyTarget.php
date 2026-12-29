<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * A reply in a Facebook mention is a comment on the mentioning post, or on
 * the top-level comment when the mention is a comment.
 */
final readonly class FacebookReplyTarget implements ReplyTarget
{
    public function __construct(public string $commentsOn) {}

    public function network(): ReplyTargetNetwork
    {
        return ReplyTargetNetwork::Facebook;
    }

    /** @return array{network: string, comments_on: string} */
    public function toArray(): array
    {
        return ['network' => $this->network()->value, 'comments_on' => $this->commentsOn];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) data_get($data, 'comments_on'));
    }
}
