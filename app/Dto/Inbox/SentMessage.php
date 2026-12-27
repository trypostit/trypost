<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Enums\Inbox\ReviewReplyState;
use Carbon\CarbonImmutable;

final readonly class SentMessage
{
    public function __construct(
        public string $platformMessageId,
        public ?string $platformUrl,
        public CarbonImmutable $platformCreatedAt,
        public ?ReplyTarget $replyTarget = null,
        public ?ReviewReplyState $reviewReplyState = null,
    ) {}
}
