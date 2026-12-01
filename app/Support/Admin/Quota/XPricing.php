<?php

declare(strict_types=1);

namespace App\Support\Admin\Quota;

/** @see https://docs.x.com/x-api/getting-started/pricing */
final class XPricing
{
    public const float POST_READ = 0.005;

    public const float POST_CREATE_PLAIN = 0.015;

    public const float POST_CREATE_WITH_LINK = 0.20;
}
