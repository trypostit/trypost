<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait TalliesRows
{
    /**
     * @param  Builder<static>  $query
     * @param  array<int|string, string>  $columns  a string key is the column's alias
     */
    public function scopeTallyBy(Builder $query, array $columns): void
    {
        $query->select(collect($columns)->map(fn (string $column, int|string $alias): string => is_int($alias) ? $column : "{$column} as {$alias}")->values()->all())
            ->selectRaw('count(*) as total')
            ->groupBy(collect($columns)->values()->all());
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWithEarliest(Builder $query, string $column, string $alias): void
    {
        $grammar = $query->getQuery()->getGrammar();

        $query->selectRaw("min({$grammar->wrap($column)}) as {$grammar->wrap($alias)}");
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWithLatest(Builder $query, string $column, string $alias): void
    {
        $grammar = $query->getQuery()->getGrammar();

        $query->selectRaw("max({$grammar->wrap($column)}) as {$grammar->wrap($alias)}");
    }
}
