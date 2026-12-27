<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Analytics\DiscoveredPublication;
use App\Exceptions\TokenExpiredException;
use Illuminate\Support\Collection;

/**
 * The reply roots of a mentions read: which are the channel's posts, the
 * publication of each, which could not be read for now, whether one of them
 * could not be paid for, and the token expiry that stopped the root reads.
 */
final readonly class XRootClassification
{
    /**
     * @param  array<string, bool>  $known
     * @param  array<string, DiscoveredPublication|null>  $publications
     * @param  Collection<int, string>  $unread
     */
    public function __construct(
        public array $known,
        public array $publications,
        public Collection $unread,
        public bool $isUnfunded,
        public ?TokenExpiredException $failure,
    ) {}

    public static function unlooked(): self
    {
        return new self([], [], collect(), false, null);
    }

    public function isChannelRoot(string $conversationId): bool
    {
        return data_get($this->known, $conversationId) === true;
    }

    public function publication(string $conversationId): ?DiscoveredPublication
    {
        return data_get($this->publications, $conversationId);
    }
}
