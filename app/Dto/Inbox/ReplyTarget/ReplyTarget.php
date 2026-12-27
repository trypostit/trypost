<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * Where on the network a reply to a stored message goes, built when the
 * message is read and stored in `reply_target`. A read hands it over as
 * toArray() under META_KEY of its meta, which is queued as JSON.
 */
interface ReplyTarget
{
    public const string META_KEY = 'reply_target';

    public function network(): ReplyTargetNetwork;

    /** @return array<string, mixed> */
    public function toArray(): array;
}
