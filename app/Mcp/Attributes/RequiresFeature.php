<?php

declare(strict_types=1);

namespace App\Mcp\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresFeature
{
    /**
     * @param  class-string  $feature
     */
    public function __construct(public string $feature) {}
}
