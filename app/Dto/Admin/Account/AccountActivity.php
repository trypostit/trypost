<?php

declare(strict_types=1);

namespace App\Dto\Admin\Account;

use Illuminate\Support\Collection;

/** What each account did in a period, keyed by account id; an account that did nothing has no key. */
final readonly class AccountActivity
{
    /**
     * @param  Collection<string, int>  $sent
     * @param  Collection<string, int>  $previousSent
     * @param  Collection<string, int>  $automated
     * @param  Collection<string, int>  $failed
     * @param  Collection<string, array{total: int, disconnected: int}>  $channels
     */
    public function __construct(
        public Collection $sent,
        public Collection $previousSent,
        public Collection $automated,
        public Collection $failed,
        public Collection $channels,
    ) {}

    public function sentBy(string $accountId): int
    {
        return (int) $this->sent->get($accountId, 0);
    }

    public function previousSentBy(string $accountId): int
    {
        return (int) $this->previousSent->get($accountId, 0);
    }

    public function automatedBy(string $accountId): int
    {
        return (int) $this->automated->get($accountId, 0);
    }

    public function failedBy(string $accountId): int
    {
        return (int) $this->failed->get($accountId, 0);
    }

    /** @return Collection<string, int> Each account's channels that still publish, disconnected ones left out. */
    public function connectedChannels(): Collection
    {
        return $this->channels->map(fn (array $channels): int => data_get($channels, 'total') - data_get($channels, 'disconnected'));
    }

    /** @return array{total: int, disconnected: int}|null */
    public function channelsOf(string $accountId): ?array
    {
        return $this->channels->get($accountId);
    }
}
