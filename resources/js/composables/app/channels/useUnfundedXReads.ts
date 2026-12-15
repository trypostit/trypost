import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

/** The wallet to warn about when the channel's Insights are on and the balance doesn't cover its daily X read. */
export const useUnfundedXReads = (
    unfunded: () => boolean,
    analyticsEnabled: () => boolean,
) => {
    const page = usePage<SharedData>();

    return computed((): WalletStatus | null => {
        if (!unfunded()) {
            return null;
        }

        if (!analyticsEnabled()) {
            return null;
        }

        if (!filled(page.props.walletStatus)) {
            return null;
        }

        return page.props.walletStatus;
    });
};
