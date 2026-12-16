<?php

declare(strict_types=1);

namespace App\Actions\Admin\Offer;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Collection;

class ListOffers
{
    /** @return Collection<int, Offer> */
    public static function execute(): Collection
    {
        return Offer::query()
            ->withCount(['accounts', 'redemptions'])
            ->orderByDesc('starts_at')
            ->orderBy('slug')
            ->get();
    }
}
