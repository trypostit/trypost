import { safeHref } from '@/lib/app/safeHref';

export interface TextPart {
    text: string;
    href?: string;
}

const URL_PATTERN = /https?:\/\/[^\s<>()]+/g;

const TRAILING_PUNCTUATION = /[.,;:!?'"]+$/;

/** A message body cut into plain text and the http(s) links it holds, so each link can open on its own. */
export const textParts = (body: string): TextPart[] => {
    const parts: TextPart[] = [];
    let cursor = 0;

    for (const match of body.matchAll(URL_PATTERN)) {
        const url = match[0].replace(TRAILING_PUNCTUATION, '');
        const start = match.index;
        const href = safeHref(url);

        if (start > cursor) {
            parts.push({ text: body.slice(cursor, start) });
        }

        parts.push({ text: url, href });
        cursor = start + url.length;
    }

    if (cursor < body.length) {
        parts.push({ text: body.slice(cursor) });
    }

    return parts;
};
