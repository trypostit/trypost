/**
 * Where each network's connect flow starts, and the URL that reconnects a
 * channel through it. Plain functions with no Vue or Inertia, so a Node
 * harness can run them with a stubbed `window.location`.
 */
import { filled } from '@/lib/helpers';
import { connect as blueskyConnect } from '@/routes/app/social/bluesky';
import { connect as discordConnect } from '@/routes/app/social/discord';
import { connect as facebookConnect } from '@/routes/app/social/facebook';
import { connect as googleBusinessConnect } from '@/routes/app/social/google-business';
import { connect as instagramConnect } from '@/routes/app/social/instagram';
import { connect as instagramFacebookConnect } from '@/routes/app/social/instagram-facebook';
import { connect as linkedinConnect } from '@/routes/app/social/linkedin';
import { connect as linkedinPageConnect } from '@/routes/app/social/linkedin-page';
import { connect as mastodonConnect } from '@/routes/app/social/mastodon';
import { connect as pinterestConnect } from '@/routes/app/social/pinterest';
import { connect as threadsConnect } from '@/routes/app/social/threads';
import { connect as tiktokConnect } from '@/routes/app/social/tiktok';
import { connect as xConnect } from '@/routes/app/social/x';
import { connect as youtubeConnect } from '@/routes/app/social/youtube';
import { Platform } from '@/types/app/platform';

const CONNECT_ROUTES: Record<
    string,
    { url: (options?: { query?: Record<string, string> }) => string }
> = {
    [Platform.Bluesky]: blueskyConnect,
    [Platform.Discord]: discordConnect,
    [Platform.Facebook]: facebookConnect,
    [Platform.GoogleBusiness]: googleBusinessConnect,
    [Platform.Instagram]: instagramConnect,
    [Platform.InstagramFacebook]: instagramFacebookConnect,
    [Platform.LinkedIn]: linkedinConnect,
    [Platform.LinkedInPage]: linkedinPageConnect,
    [Platform.Mastodon]: mastodonConnect,
    [Platform.Pinterest]: pinterestConnect,
    [Platform.Threads]: threadsConnect,
    [Platform.TikTok]: tiktokConnect,
    [Platform.X]: xConnect,
    [Platform.YouTube]: youtubeConnect,
};

/**
 * The connect flow a platform starts from. A LinkedIn Page has its own route,
 * which hands over to LinkedIn's when no LinkedIn app is set up for pages.
 */
export const connectEntry = (platform: string): string => platform;

/**
 * The URL that starts the network's connect flow and comes back to this page,
 * reconnecting `reconnectId` when given; none for a network that connects in
 * place (Telegram's dialog).
 */
export const connectUrl = (
    platform: string,
    reconnectId?: string,
): string | undefined => {
    const route = CONNECT_ROUTES[connectEntry(platform)];

    if (!filled(route)) {
        return undefined;
    }

    const query: Record<string, string> = { return_to: window.location.pathname };

    if (filled(reconnectId)) {
        query.reconnect = reconnectId;
    }

    return route.url({ query });
};
