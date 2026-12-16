import Bluesky from '@thesvg/vue/bluesky';
import Discord from '@thesvg/vue/discord';
import Facebook from '@thesvg/vue/facebook';
import GoogleBusinessProfile from '@thesvg/vue/google-business-profile';
import Instagram from '@thesvg/vue/instagram';
import Linkedin from '@thesvg/vue/linkedin';
import Mastodon from '@thesvg/vue/mastodon';
import Pinterest from '@thesvg/vue/pinterest';
import Telegram from '@thesvg/vue/telegram';
import Threads from '@thesvg/vue/threads';
import Tiktok from '@thesvg/vue/tiktok';
import X from '@thesvg/vue/x';
import Youtube from '@thesvg/vue/youtube';
import type { Component } from 'vue';

import { derivesContentType } from '@/lib/app/derivedContentType';
import { filled } from '@/lib/helpers';
import { ContentType, type ContentTypeValue } from '@/types/app/content-type';
import { Platform } from '@/types/platform';

const PLATFORM_LOGOS: Record<string, Component> = {
    [Platform.LinkedIn]: Linkedin,
    [Platform.LinkedInPage]: Linkedin,
    [Platform.X]: X,
    [Platform.TikTok]: Tiktok,
    [Platform.Instagram]: Instagram,
    [Platform.InstagramFacebook]: Instagram,
    [Platform.Facebook]: Facebook,
    [Platform.YouTube]: Youtube,
    [Platform.Threads]: Threads,
    [Platform.Bluesky]: Bluesky,
    [Platform.Pinterest]: Pinterest,
    [Platform.Mastodon]: Mastodon,
    [Platform.Telegram]: Telegram,
    [Platform.Discord]: Discord,
    [Platform.GoogleBusiness]: GoogleBusinessProfile,
};

/**
 * How a network's logo sits in its tile: the color behind it (none when the logo already fills its
 * square; white under LinkedIn's "in" and Pinterest's "P", which are cut out of the logo, and only
 * inside Pinterest's round logo), the tile a badge on an avatar uses instead (Google Business), and the part of a logo's artwork to show when it carries its own
 * margin (Google Business), how far in it sits, and how a one-color mark turns white on that color (its root fill,
 * its paths' fill, or the text color its base layer reads). YouTube has no tile: its rules forbid
 * cropping or framing the logo, so it is drawn whole.
 */
export type WhiteMark = 'root' | 'paths' | 'color';

export type PlatformLogoTile = {
    ground: string | null;
    inset: number;
    whiteMark: WhiteMark | null;
    round?: boolean;
    viewBox?: string;
    badge?: PlatformLogoTile;
};

const FULL_LOGO: PlatformLogoTile = { ground: null, inset: 0, whiteMark: null };

const PLATFORM_TILES: Record<string, PlatformLogoTile> = {
    [Platform.LinkedIn]: { ground: '#FFFFFF', inset: 0, whiteMark: null },
    [Platform.LinkedInPage]: { ground: '#FFFFFF', inset: 0, whiteMark: null },
    [Platform.X]: { ground: '#000000', inset: 0.22, whiteMark: 'root' },
    [Platform.TikTok]: { ground: '#000000', inset: 0.16, whiteMark: 'color' },
    [Platform.Instagram]: FULL_LOGO,
    [Platform.InstagramFacebook]: FULL_LOGO,
    [Platform.Facebook]: { ground: '#0866FF', inset: 0, whiteMark: null },
    [Platform.YouTube]: FULL_LOGO,
    [Platform.Threads]: { ground: '#000000', inset: 0.2, whiteMark: null },
    [Platform.Bluesky]: { ground: '#1185FE', inset: 0.2, whiteMark: 'paths' },
    [Platform.Pinterest]: { ground: '#FFFFFF', inset: 0, whiteMark: null, round: true },
    [Platform.Mastodon]: { ground: '#6364FF', inset: 0.16, whiteMark: null },
    [Platform.Telegram]: { ground: '#229ED9', inset: 0, whiteMark: null },
    [Platform.Discord]: { ground: '#5865F2', inset: 0.2, whiteMark: 'paths' },
    [Platform.GoogleBusiness]: {
        ground: null,
        inset: 0,
        whiteMark: null,
        viewBox: '8 8 176 176',
        badge: { ground: '#FFFFFF', inset: 0.18, whiteMark: null },
    },
};

export const WHITE_MARK_CLASSES: Record<WhiteMark, string> = {
    root: 'fill-white',
    paths: '[&_path]:fill-white',
    color: 'text-white',
};

export const WHITE_MARK_CSS: Record<WhiteMark, string> = {
    root: 'svg{fill:#fff}',
    paths: 'path{fill:#fff}',
    color: 'svg{color:#fff}',
};

/** Width over height of the YouTube logo (its 256 × 180 artwork); every other logo is square. */
const YOUTUBE_ASPECT = 256 / 180;

const PLATFORM_LABELS: Record<string, string> = {
    [Platform.LinkedIn]: 'LinkedIn',
    [Platform.LinkedInPage]: 'LinkedIn Page',
    [Platform.X]: 'X',
    [Platform.TikTok]: 'TikTok',
    [Platform.Instagram]: 'Instagram',
    [Platform.InstagramFacebook]: 'Instagram',
    [Platform.Facebook]: 'Facebook',
    [Platform.YouTube]: 'YouTube',
    [Platform.Threads]: 'Threads',
    [Platform.Bluesky]: 'Bluesky',
    [Platform.Pinterest]: 'Pinterest',
    [Platform.Mastodon]: 'Mastodon',
    [Platform.Telegram]: 'Telegram',
    [Platform.Discord]: 'Discord',
    [Platform.GoogleBusiness]: 'Google Business',
};

const PLATFORM_CONTENT_TYPES: Readonly<Record<string, ContentTypeValue[]>> = {
    [Platform.Instagram]: [ContentType.InstagramFeed, ContentType.InstagramReel, ContentType.InstagramStory],
    [Platform.InstagramFacebook]: [
        ContentType.InstagramFeed,
        ContentType.InstagramReel,
        ContentType.InstagramStory,
    ],
    [Platform.LinkedIn]: [ContentType.LinkedInPost],
    [Platform.LinkedInPage]: [ContentType.LinkedInPagePost],
    [Platform.Facebook]: [ContentType.FacebookPost, ContentType.FacebookReel, ContentType.FacebookStory],
    [Platform.TikTok]: [ContentType.TikTokVideo, ContentType.TikTokPhoto],
    [Platform.YouTube]: [ContentType.YouTubeShort],
    [Platform.X]: [ContentType.XPost, ContentType.XPoll],
    [Platform.Threads]: [ContentType.ThreadsPost, ContentType.ThreadsGhostPost, ContentType.ThreadsPoll],
    [Platform.Pinterest]: [ContentType.PinterestPin, ContentType.PinterestVideoPin, ContentType.PinterestCarousel],
    [Platform.Bluesky]: [ContentType.BlueskyPost],
    [Platform.Mastodon]: [ContentType.MastodonPost, ContentType.MastodonPoll],
    [Platform.Telegram]: [ContentType.TelegramPost],
    [Platform.Discord]: [ContentType.DiscordMessage],
    [Platform.GoogleBusiness]: [ContentType.GoogleBusinessPost],
};

const PLATFORM_CONTENT_TYPE_BADGES: Readonly<Record<string, ContentTypeValue[]>> = {
    [Platform.Instagram]: [ContentType.InstagramReel, ContentType.InstagramStory],
    [Platform.InstagramFacebook]: [ContentType.InstagramReel, ContentType.InstagramStory],
    [Platform.Facebook]: [ContentType.FacebookReel, ContentType.FacebookStory],
    [Platform.Threads]: [ContentType.ThreadsGhostPost, ContentType.ThreadsPoll],
    [Platform.X]: [ContentType.XPoll],
    [Platform.Mastodon]: [ContentType.MastodonPoll],
};

export interface ContentTypeOption {
    value: ContentTypeValue;
    labelKey: string;
    disabledReasonKey?: string;
}

export const getPlatformLogo = (platform: string): Component =>
    PLATFORM_LOGOS[platform] ?? PLATFORM_LOGOS[Platform.LinkedIn];

export const getPlatformLogoTile = (platform: string): PlatformLogoTile =>
    PLATFORM_TILES[platform] ?? FULL_LOGO;

export const getPlatformLogoAspect = (platform: string): number => {
    if (platform === Platform.YouTube) {
        return YOUTUBE_ASPECT;
    }

    return 1;
};

export const getPlatformLabel = (platform: string): string =>
    PLATFORM_LABELS[platform] ?? platform;

const translationKeyFor = (contentType: string): string => `posts.content_types.${contentType}.label`;

export const getContentTypeOptions = (platform: string): ContentTypeOption[] =>
    (PLATFORM_CONTENT_TYPES[platform] ?? []).map((value) => ({
        value,
        labelKey: translationKeyFor(value),
    }));

const LONE_CONTENT_TYPE_RADIO_PLATFORMS = new Set(['youtube']);

/**
 * The content types the composer offers as radios. A single type shows only
 * where it gets a lone radio (YouTube "Short"); networks that derive their type
 * from the media (Pinterest, TikTok) offer none.
 */
export const getPickableContentTypeOptions = (
    platform: string,
): ContentTypeOption[] => {
    const options = derivesContentType(platform)
        ? []
        : getContentTypeOptions(platform);

    return options.length > 1 || LONE_CONTENT_TYPE_RADIO_PLATFORMS.has(platform)
        ? options
        : [];
};

/** Whether the user picks a format on this platform, or it only has one. */
export const hasMultipleContentTypes = (platform: string): boolean =>
    getContentTypeOptions(platform).length > 1;

/** Translation key for a format explicitly shown as a badge on post cards. */
export const getContentTypeBadgeKey = (
    platform: string,
    contentType: ContentTypeValue | null,
): string | null => {
    if (!filled(contentType)) {
        return null;
    }

    if (!PLATFORM_CONTENT_TYPE_BADGES[platform]?.includes(contentType)) {
        return null;
    }

    return translationKeyFor(contentType);
};
