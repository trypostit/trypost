<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Enums\Inbox\MessageDirection;
use Carbon\CarbonImmutable;

final readonly class MetaDirectMessageNode
{
    public function __construct(
        public string $participantId,
        public string $messageId,
        public MessageDirection $direction,
        public ?string $text,
        public MetaMessageParts $parts,
        public CarbonImmutable $at,
    ) {}
}
