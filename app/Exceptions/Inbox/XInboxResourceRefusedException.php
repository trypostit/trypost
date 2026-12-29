<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

/**
 * X refused the one resource asked for (gone or not visible to the channel),
 * not the channel itself: a 402 or 403 without such a problem type is about
 * the account or the app and may pass.
 */
final class XInboxResourceRefusedException extends XInboxReadFailedException {}
