import { MastodonVisibility } from '@/types/app/mastodon-visibility';

export const mastodonDefaultMeta = (): Record<string, unknown> => ({
    visibility: MastodonVisibility.Public,
});
