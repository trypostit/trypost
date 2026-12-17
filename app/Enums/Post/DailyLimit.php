<?php

declare(strict_types=1);

namespace App\Enums\Post;

enum DailyLimit: string
{
    case Channel = 'channel';
    case FacebookReels = 'facebook_reels';
    case YouTubeApp = 'youtube_app';
    case NetworkQuota = 'network_quota';
}
