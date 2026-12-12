import { isNumber } from '@/lib/helpers';
import { formatPercentChange } from '@/lib/utils';
import type { StatChange } from '@/types/admin/shared';

/** The server compares the periods (`MetricComparison`); a null change has no past to compare with. */
export const metricChange = (change: number | null, inverted = false): StatChange | null => {
    if (isNumber(change)) {
        return { value: change, label: formatPercentChange(change, 1), inverted };
    }

    return null;
};
