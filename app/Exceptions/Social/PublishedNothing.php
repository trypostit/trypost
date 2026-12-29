<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

/**
 * The network said nothing was published although a write reached it (a
 * Threads container that failed, expired or is gone), so an inbox reply that
 * stops there can be sent again.
 */
interface PublishedNothing {}
