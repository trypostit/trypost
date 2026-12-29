<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * A Bluesky reply names its parent and its thread root by URI and CID; the
 * URI is the message's id, the CID is kept here.
 */
final readonly class BlueskyReplyTarget implements ReplyTarget
{
    public function __construct(public string $cid) {}

    public function network(): ReplyTargetNetwork
    {
        return ReplyTargetNetwork::Bluesky;
    }

    /** @return array{network: string, cid: string} */
    public function toArray(): array
    {
        return ['network' => $this->network()->value, 'cid' => $this->cid];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) data_get($data, 'cid'));
    }
}
