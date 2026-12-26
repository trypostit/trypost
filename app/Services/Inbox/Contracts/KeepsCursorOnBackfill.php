<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

/**
 * A driver whose network sends no webhooks reads everything through its
 * polls, so a backfill (a reconnect) resumes from the stored cursor instead of
 * reading the backfill window again.
 */
interface KeepsCursorOnBackfill {}
