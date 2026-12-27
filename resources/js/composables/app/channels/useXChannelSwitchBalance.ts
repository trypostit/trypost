import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

export const useXChannelSwitchBalance = (
    unfunded: () => boolean,
    enabled: () => boolean,
) => {
    const page = usePage<SharedData>();

    return computed((): WalletStatus | null => {
        if (!unfunded()) {
            return null;
        }

        if (!enabled()) {
            return null;
        }

        if (!filled(page.props.walletStatus)) {
            return null;
        }

        return page.props.walletStatus;
    });
};
