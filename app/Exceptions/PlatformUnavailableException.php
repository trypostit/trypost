<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Exceptions\Social\SocialPublishException;
use Exception;

/**
 * Raised when a social platform operation is temporarily unavailable or still
 * processing. Distinct from TokenExpiredException because the account's token
 * is not provably invalid. Callers should retry later instead of disconnecting
 * the user or reporting a definitive publish failure.
 */
class PlatformUnavailableException extends Exception
{
    /**
     * A `failure` is what the post fails with once the retries are spent,
     * in place of the generic "stayed unavailable" message. Retry delays
     * replace the fixed delay and limit with a ladder: the n-th retry waits
     * the n-th delay, on the outage counter, and the ladder's length is the
     * limit.
     *
     * @param  array<string, mixed>  $context
     * @param  list<int>  $retryDelaysSeconds
     */
    public function __construct(
        string $message = 'Platform API is unavailable',
        public ?int $httpStatus = null,
        public array $context = [],
        public ?int $retryDelaySeconds = null,
        public ?int $maxRetries = null,
        public ?SocialPublishException $failure = null,
        public array $retryDelaysSeconds = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return array_filter([
            'http_status' => $this->httpStatus,
            ...$this->context,
        ], fn (mixed $value): bool => $value !== null);
    }
}
