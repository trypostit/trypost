<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

trait TalliesRows
{
    /**
     * A column may carry an alias (`x as y`); the group uses the column itself.
     *
     * @param  Builder<static>  $query
     * @param  list<string>  $columns
     */
    public function scopeTallyBy(Builder $query, array $columns): void
    {
        $query->select($columns)
            ->selectRaw('count(*) as total')
            ->groupBy(collect($columns)->map(fn (string $column): string => Str::before($column, ' as '))->all());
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
