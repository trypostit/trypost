<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Illuminate\Http\Client\Response;
use Throwable;

final readonly class XPagesRead
{
    /** @param  list<Response>  $responses */
    private function __construct(
        public array $responses,
        public ?Throwable $stopped,
    ) {}

    /** @param  list<Response>  $responses */
    public static function complete(array $responses): self
    {
        return new self($responses, null);
    }

    /** @param  list<Response>  $responses */
    public static function stoppedBy(array $responses, Throwable $stopped): self
    {
        return new self($responses, $stopped);
    }
}
