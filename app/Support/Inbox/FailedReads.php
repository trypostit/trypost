<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use Illuminate\Support\Arr;
use Throwable;

/**
 * The failed reads of each id a poll keeps in its cursor. Past the maximum the
 * id is forgotten and reported once (redacted), so it can never hold a backlog
 * forever.
 */
final class FailedReads
{
    /**
     * @param  array<string, int>  $counts
     */
    public function __construct(private readonly int $maxAttempts, private array $counts) {}

    public function givesUp(string $id, Throwable $exception): bool
    {
        $this->counts[$id] = ($this->counts[$id] ?? 0) + 1;

        if ($this->counts[$id] < $this->maxAttempts) {
            return false;
        }

        $this->forget($id);
        RedactedError::report($exception);

        return true;
    }

    public function forget(string $id): void
    {
        Arr::forget($this->counts, $id);
    }

    /** @return array<string, int> */
    public function all(): array
    {
        return $this->counts;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    public function among(array $ids): array
    {
        return Arr::only($this->counts, $ids);
    }
}
