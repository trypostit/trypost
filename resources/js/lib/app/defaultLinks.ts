import type { PreviewLink } from '@/types/app/preview-link';

const TOKEN =
    /(^|[^\p{L}\p{N}_])(https?:\/\/\S*[^\s.,!?;:)'"]|www\.\S*[^\s.,!?;:)'"]|[#@][\p{L}\p{N}_]+)/gu;

export const defaultLinks = (text: string): PreviewLink[] =>
    Array.from(text.matchAll(TOKEN), (match) => ({
        kind: /^[#@]/.test(match[2]) ? 'tag' : 'link',
        start: match.index + match[1].length,
        value: match[2],
    }));
