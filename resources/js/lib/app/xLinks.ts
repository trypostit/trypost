import { filled } from '@/lib/helpers';

const LINK_PATTERN =
    /(^|[^\p{L}\p{N}\p{M}_@/.])((?:https?:\/\/(?:[^\s/@]+@)?)?(?:www\.)?)((?:[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}-]*[\p{L}\p{N}\p{M}])?\.)+([\p{L}\p{N}\p{M}-]{2,63}))(?![\p{L}\p{N}\p{M}-])((?:\/\S*)?)/giu;

export const containsXLink = (
    text: string,
    tlds: ReadonlySet<string>,
): boolean => {
    for (const match of text.matchAll(LINK_PATTERN)) {
        const prefix = match[2];
        const tld = match[4];

        if (filled(prefix)) {
            return true;
        }

        if (tlds.has(tld.toLowerCase())) {
            return true;
        }
    }

    return false;
};
