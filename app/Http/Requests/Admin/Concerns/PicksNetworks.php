<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Concerns;

use App\Enums\SocialAccount\Platform;
use App\Support\Admin\NetworkFilter;

trait PicksNetworks
{
    /**
     * @return list<string>
     */
    public function networks(): array
    {
        return collect($this->validated('networks', []))->values()->all();
    }

    /**
     * @return list<Platform>
     */
    public function platforms(): array
    {
        return NetworkFilter::platformsFor($this->networks());
    }
}
