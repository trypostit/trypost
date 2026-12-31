import { byteLength } from '@/lib/app/characters';
import type { PreviewLink } from '@/types/app/preview-link';

/**
 * Mirror of `BlueskyPublisher::parseFacets()`, kept equal by `BlueskyPublisherTest`. No
 * lookbehind (Safari < 16.4): what comes before a match is consumed or checked apart.
 */
const URL = /https?:\/\/[^\s\u0085]+/gu;

const BARE_LINK =
    /(^|[^\p{L}\p{N}@#＃._-])((?:[a-z0-9-]+\.)+[a-z]{2,}[/?#][^\s\u0085]*)/giu;

const MENTION =
    /@(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?!(?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?@)/gu;

const EMAIL_NAME_BEFORE_MENTION =
    /(?:[\p{Script=Latin}\p{Script=Cyrillic}\p{Script=Greek}\p{N}]|[\p{Script=Latin}\p{Script=Cyrillic}\p{Script=Greek}]\p{M}|[\p{L}\p{N}][_+-])$/u;

/** UTF-16 units that hold the two characters `EMAIL_NAME_BEFORE_MENTION` reads. */
const UNITS_BEFORE_MENTION = 4;

const HASHTAG =
    /[#＃](?![\uFE0F\u20E3])(?=[\p{Nd}_-]*[^\p{Nd}\s\p{P}\u0085\u200B\u200E\u200F\u2060\uFEFF])(?:[_-]*[^\s\p{P}\u0085\u200B\u200E\u200F\u2060\uFEFF])+/gu;

const MAX_TAG_GRAPHEMES = 64;

const MAX_TAG_BYTES = 640;

const toSpaces = (text: string): string => ' '.repeat(text.length);

const blankOutLinks = (text: string): string =>
    text
        .replace(URL, toSpaces)
        .replace(
            BARE_LINK,
            (_match, before: string, link: string) => `${before}${toSpaces(link)}`,
        );

const trimTrailingPunctuation = (url: string): string => {
    const trimmed = url.replace(/[.,;:!?]$/, '');

    if (trimmed.endsWith(')') && !trimmed.includes('(')) {
        return trimmed.slice(0, -1);
    }

    return trimmed;
};

const belongsToEmail = (text: string, start: number): boolean =>
    EMAIL_NAME_BEFORE_MENTION.test(
        text.slice(Math.max(0, start - UNITS_BEFORE_MENTION), start),
    );

const fitsTagLimits = (tag: string): boolean => {
    if (byteLength(tag) > MAX_TAG_BYTES) {
        return false;
    }

    return (
        Array.from(new Intl.Segmenter().segment(tag)).length <=
        MAX_TAG_GRAPHEMES
    );
};

export const blueskyLinks = (text: string): PreviewLink[] => {
    const textOutsideLinks = blankOutLinks(text);

    const urls = Array.from(text.matchAll(URL), (match): PreviewLink => ({
        kind: 'link',
        start: match.index,
        value: trimTrailingPunctuation(match[0]),
    }));

    const mentions = Array.from(
        textOutsideLinks.matchAll(MENTION),
        (match): PreviewLink => ({
            kind: 'tag',
            start: match.index,
            value: match[0],
        }),
    ).filter(({ start }) => !belongsToEmail(textOutsideLinks, start));

    const hashtags = Array.from(
        textOutsideLinks.matchAll(HASHTAG),
        (match): PreviewLink => ({
            kind: 'tag',
            start: match.index,
            value: match[0],
        }),
    ).filter(({ value }) => fitsTagLimits(value.slice(1)));

    return [...urls, ...mentions, ...hashtags].sort(
        (first, second) => first.start - second.start,
    );
};
