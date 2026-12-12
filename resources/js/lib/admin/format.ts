import date from '@/date';
import { filled, isNumber } from '@/lib/helpers';
import { formatFullNumber, MISSING_VALUE } from '@/lib/utils';

export const orDash = (value: string | null | undefined): string => {
    if (filled(value)) {
        return value;
    }

    return MISSING_VALUE;
};

/** When an account last posted, or "Never". */
export const lastPostLabel = (postedAt: string | null): string => {
    if (filled(postedAt)) {
        return date.diffForHumans(postedAt);
    }

    return 'Never';
};

export const humanize = (value: string | null | undefined): string => {
    if (filled(value)) {
        const words = value.replaceAll('_', ' ');

        return `${words.charAt(0).toUpperCase()}${words.slice(1)}`;
    }

    return MISSING_VALUE;
};

export const joinFilled = (parts: (string | null | undefined)[]): string =>
    parts.filter((part) => filled(part)).join(' · ');

export const countLabel = (count: number, singular: string, plural: string): string => {
    if (count === 1) {
        return `1 ${singular}`;
    }

    return `${formatFullNumber(count)} ${plural}`;
};

export const countOrZero = <Key extends PropertyKey>(counts: Partial<Record<Key, number>>, key: Key): number => {
    const count = counts[key];

    if (isNumber(count)) {
        return count;
    }

    return 0;
};

export const firstError = (errors: Record<string, string>, fallback: string): string => {
    const [message] = Object.values(errors);

    if (filled(message)) {
        return message;
    }

    return fallback;
};

export const percentOf = (part: number, whole: number): number => {
    if (whole === 0) {
        return 0;
    }

    return (part / whole) * 100;
};
