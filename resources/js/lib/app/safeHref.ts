import { filled } from '@/lib/helpers';

const SAFE_PROTOCOLS = ['http:', 'https:'];

const hasSafeProtocol = (url: string): boolean => {
    try {
        return SAFE_PROTOCOLS.includes(new URL(url).protocol);
    } catch {
        return false;
    }
};

/**
 * A URL a network sent, kept only when it is an absolute http(s) link, so a
 * `javascript:` or `data:` value can never end up in an `href`.
 */
export const safeHref = (
    url: string | null | undefined,
): string | undefined => {
    if (!filled(url) || !hasSafeProtocol(url)) {
        return undefined;
    }

    return url;
};
