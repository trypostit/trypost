import { LIKES_KEYS, YOUTUBE_NAME_KEYS } from '@/lib/app/youtubeNameKeys';
import { blank, filled } from '@/lib/helpers';
import { Platform } from '@/types/platform';

const ANALYTICS_PREFIX = 'analytics.';

const analyticsPath = (key: string): string | null => {
    if (!key.startsWith(ANALYTICS_PREFIX)) {
        return null;
    }

    return key.slice(ANALYTICS_PREFIX.length);
};

/** Metrics TryPost works out across posts, which YouTube's API does not give; never shown for YouTube alone. */
export const WORKED_OUT_METRICS: readonly string[] = ['engagement_rate', 'average_watch_time_seconds'];

export const isOnlyYouTube = (platforms: string[]): boolean => {
    if (blank(platforms)) {
        return false;
    }

    return platforms.every((platform) => platform === Platform.YouTube);
};

/** The lang key to show: YouTube's own words (subscribers, likes) when only YouTube is in view. */
export const youtubeNameKey = (key: string, onlyYouTube: boolean): string => {
    const path = analyticsPath(key);

    if (!onlyYouTube) {
        return key;
    }

    if (!filled(path)) {
        return key;
    }

    if (!YOUTUBE_NAME_KEYS.includes(path)) {
        return key;
    }

    return `${ANALYTICS_PREFIX}youtube.${path}`;
};

export const isYouTubeLikes = (key: string, onlyYouTube: boolean): boolean => {
    const path = analyticsPath(key);

    if (!onlyYouTube) {
        return false;
    }

    if (!filled(path)) {
        return false;
    }

    return LIKES_KEYS.includes(path);
};
