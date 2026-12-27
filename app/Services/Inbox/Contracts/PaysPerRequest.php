<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

use Closure;

/**
 * A driver whose network bills every read and send: a backfill keeps the stored cursor, and a send that may have gone out is never sent again.
 */
interface PaysPerRequest
{
    /**
     * @param  Closure(): void  $markAttempted  runs once the send is charged, right before it goes out
     */
    public function beforeSending(Closure $markAttempted): static;
}
