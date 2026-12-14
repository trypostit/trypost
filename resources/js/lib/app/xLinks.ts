import { filled } from '@/lib/helpers';

const LINK_PATTERN =
    /(^|[^\p{L}\p{N}\p{M}_@/.])((?:https?:\/\/(?:[^\s/@]+@)?)?(?:www\.)?)((?:[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}-]*[\p{L}\p{N}\p{M}])?\.)+([\p{L}\p{N}\p{M}-]{2,63}))(?![\p{L}\p{N}\p{M}-])((?:\/\S*)?)/giu;

const tldSets = new WeakMap<readonly string[], ReadonlySet<string>>();

const tldSetOf = (tlds: readonly string[]): ReadonlySet<string> => {
    const cached = tldSets.get(tlds);

    if (filled(cached)) {
        return cached;
    }

    const set = new Set(tlds);
    tldSets.set(tlds, set);

    return set;
};

export const containsXLink = (
    text: string,
    tlds: readonly string[],
): boolean => {
    const knownTlds = tldSetOf(tlds);

    for (const match of text.matchAll(LINK_PATTERN)) {
        const prefix = match[2];
        const tld = match[4];

        if (filled(prefix)) {
            return true;
        }

        if (knownTlds.has(tld.toLowerCase())) {
            return true;
        }
    }

    return false;
};
