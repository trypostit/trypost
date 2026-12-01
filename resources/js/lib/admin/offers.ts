import { percentOf } from '@/lib/admin/format';
import { formatPercent, MISSING_VALUE } from '@/lib/utils';

export const offerConversion = (redeemed: number, claimed: number): string => {
    if (claimed === 0) {
        return MISSING_VALUE;
    }

    return formatPercent(percentOf(redeemed, claimed), 1);
};
