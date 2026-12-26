<?php

declare(strict_types=1);

namespace App\Services\Inbox\Contracts;

/**
 * A driver whose sends are paid for: a reply or direct message that may have
 * gone out is marked unconfirmed and never sent again from TryPost, so it is
 * neither posted nor charged twice.
 */
interface NeverResendsUnconfirmed {}
