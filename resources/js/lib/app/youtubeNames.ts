import { LIKES_KEYS, YOUTUBE_NAME_KEYS } from '@/lib/app/youtubeNameKeys';
import { blank, filled } from '@/lib/helpers';
import { Platform } from '@/types/platform';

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
    const youtubeKey = YOUTUBE_NAME_KEYS[key];

    if (!onlyYouTube) {
        return key;
    }

    if (!filled(youtubeKey)) {
        return key;
    }

    return youtubeKey;
};

export const isYouTubeLikes = (key: string, onlyYouTube: boolean): boolean => {
    if (!onlyYouTube) {
        return false;
    }

    return LIKES_KEYS.includes(key);
};
