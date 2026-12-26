<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum XAnalyticsEvent: string
{
    case Enabled = 'x_analytics.enabled';
    case Disabled = 'x_analytics.disabled';

    public static function toggled(bool $enabled): self
    {
        if ($enabled) {
            return self::Enabled;
        }

        return self::Disabled;
    }
}
