export type TextSegment = { text: string; href: string | null };

const URL_PATTERN = /https?:\/\/[^\s<>"']+/g;
const TRAILING_PUNCTUATION = /[.,;:!?]+$/;

const countOf = (text: string, character: string): number => text.split(character).length - 1;

const hasUnmatchedClosingParenthesis = (url: string): boolean => {
    if (!url.endsWith(')')) {
        return false;
    }

    return countOf(url, ')') > countOf(url, '(');
};

/**
 * A URL ends before the punctuation of the sentence around it, and before a
 * closing parenthesis it never opened: "View post(https://…)" links without
 * the ")".
 */
const trimUrl = (candidate: string): string => {
    let url = candidate.replace(TRAILING_PUNCTUATION, '');

    while (hasUnmatchedClosingParenthesis(url)) {
        url = url.slice(0, -1).replace(TRAILING_PUNCTUATION, '');
    }

    return url;
};

const isHttpUrl = (url: string): boolean => {
    try {
        return ['http:', 'https:'].includes(new URL(url).protocol);
    } catch {
        return false;
    }
};

export const linkSegments = (text: string): TextSegment[] => {
    const segments: TextSegment[] = [];
    let plain = '';
    let position = 0;

    for (const match of text.matchAll(URL_PATTERN)) {
        const url = trimUrl(match[0]);
        plain += text.slice(position, match.index);
        position = match.index + url.length;

        if (!isHttpUrl(url)) {
            plain += url;
            continue;
        }

        if (plain !== '') {
            segments.push({ text: plain, href: null });
        }

        segments.push({ text: url, href: url });
        plain = '';
    }

    plain += text.slice(position);

    if (plain !== '') {
        segments.push({ text: plain, href: null });
    }

    return segments;
};
