<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * Where on the network a reply to a stored message goes, built when the
 * message is read and stored in `reply_target`.
 */
interface ReplyTarget
{
    public function network(): ReplyTargetNetwork;

    /** @return array<string, mixed> */
    public function toArray(): array;
}
