import { isNumber } from '@/lib/helpers';
import { formatPercentChange } from '@/lib/utils';
import type { StatChange } from '@/types/admin/shared';

/** Mirrors the app's period comparison: no change can be told against a past of zero. */
export const percentChange = (current: number, past: number): number | null => {
    if (past === 0) {
        return null;
    }

    return ((current - past) / past) * 100;
};

export const metricChange = (current: number, past: number, inverted = false): StatChange | null => {
    const value = percentChange(current, past);

    if (isNumber(value)) {
        return { value, label: formatPercentChange(value, 1), inverted };
    }

    return null;
};
