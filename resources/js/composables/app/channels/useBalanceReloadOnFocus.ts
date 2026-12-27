import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import type { Ref } from 'vue';

import { blank } from '@/lib/helpers';
import type { WalletStatus } from '@/types/app/wallet';

/** Funds are added in another tab (the link opens billing there), so coming back to the balance warning reads the balance again. */
export const useBalanceReloadOnFocus = (
    unfundedProp: string,
    unfundedWallet: Readonly<Ref<WalletStatus | null>>,
): void => {
    const reloadBalance = (): void => {
        if (blank(unfundedWallet.value)) {
            return;
        }

        router.reload({ only: [unfundedProp, 'walletStatus'] });
    };

    useEventListener(window, 'focus', reloadBalance);
};
