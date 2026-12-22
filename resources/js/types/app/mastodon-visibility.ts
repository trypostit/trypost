import { isString } from '@/lib/helpers';

export const MastodonVisibility = {
    Public: 'public',
    Unlisted: 'unlisted',
    Private: 'private',
} as const;

export type MastodonVisibilityValue = (typeof MastodonVisibility)[keyof typeof MastodonVisibility];

export const MASTODON_VISIBILITIES: MastodonVisibilityValue[] = Object.values(MastodonVisibility);

export const isMastodonVisibility = (value: unknown): value is MastodonVisibilityValue => {
    if (!isString(value)) {
        return false;
    }

    return (MASTODON_VISIBILITIES as string[]).includes(value);
};

export const mastodonVisibilityLabelKey: Record<MastodonVisibilityValue, string> = {
    [MastodonVisibility.Public]: 'posts.form.mastodon.visibility.public',
    [MastodonVisibility.Unlisted]: 'posts.form.mastodon.visibility.unlisted',
    [MastodonVisibility.Private]: 'posts.form.mastodon.visibility.private',
};
