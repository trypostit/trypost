<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Mcp\Attributes\RequiresFeature;
use Laravel\Pennant\Feature;
use ReflectionClass;

trait RegistersWithRequiredFeature
{
    public function shouldRegister(): bool
    {
        $attribute = collect((new ReflectionClass($this))->getAttributes(RequiresFeature::class))->first();

        if (blank($attribute)) {
            return true;
        }

        return Feature::active($attribute->newInstance()->feature);
    }
}
