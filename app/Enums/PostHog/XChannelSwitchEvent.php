<?php

declare(strict_types=1);

namespace App\Enums\PostHog;

enum XChannelSwitchEvent: string
{
    case AnalyticsEnabled = 'x_analytics.enabled';
    case AnalyticsDisabled = 'x_analytics.disabled';
    case InboxEnabled = 'x_inbox.enabled';
    case InboxDisabled = 'x_inbox.disabled';

    public static function forAnalytics(bool $enabled): self
    {
        if ($enabled) {
            return self::AnalyticsEnabled;
        }

        return self::AnalyticsDisabled;
    }

    public static function forInbox(bool $enabled): self
    {
        if ($enabled) {
            return self::InboxEnabled;
        }

        return self::InboxDisabled;
    }
}
