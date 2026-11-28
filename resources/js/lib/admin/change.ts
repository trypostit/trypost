import { isNumber } from '@/lib/helpers';
import { formatPercentChange, percentChange } from '@/lib/utils';
import type { AdminChange } from '@/types/admin/shared';

export const metricChange = (current: number, past: number, inverted = false): AdminChange | null => {
    const value = percentChange(current, past);

    if (isNumber(value)) {
        return { value, label: formatPercentChange(value, 1), inverted };
    }

    return null;
};
