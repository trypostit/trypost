<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class ChannelSelection
{
    /**
     * @param  list<string>  $ids
     */
    private function __construct(
        public bool $isEvery,
        public array $ids,
        public ?string $ownPageChannelId,
    ) {}

    public static function every(): self
    {
        return new self(true, [], null);
    }

    /**
     * @param  list<string>  $ids
     */
    public static function only(array $ids): self
    {
        return new self(false, collect($ids)->unique()->values()->all(), null);
    }

    /** One channel's own inbox page (channels/{account}/inbox), where the URL holds the channel. */
    public static function ownPage(string $channelId): self
    {
        return new self(false, [$channelId], $channelId);
    }

    /**
     * A channel filter left empty in a request means every channel.
     *
     * @param  list<string>  $ids
     */
    public static function requested(array $ids): self
    {
        $named = collect($ids)->filter(fn (string $id): bool => filled($id))->values()->all();

        if (blank($named)) {
            return self::every();
        }

        return self::only($named);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, string $column = 'social_account_id'): Builder
    {
        if ($this->isEvery) {
            return $query;
        }

        return $query->whereIn($column, $this->ids);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrainToOwnPage(Builder $query, string $column = 'social_account_id'): Builder
    {
        return $query->when($this->ownPageChannelId, fn (Builder $onPage, string $channelId) => $onPage->where($column, $channelId));
    }

    public function cacheKey(): string
    {
        if ($this->isEvery) {
            return '*';
        }

        return collect($this->ids)->sort()->implode(',');
    }
}
