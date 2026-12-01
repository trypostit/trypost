<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait CountsGroups
{
    /**
     * One row per distinct value of the columns, with how many rows share it as `total`.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeCountedBy(Builder $query, string ...$columns): Builder
    {
        return $query->select($columns)->selectRaw('count(*) as total')->groupBy($columns);
    }
}
