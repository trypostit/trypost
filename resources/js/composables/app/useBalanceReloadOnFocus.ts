import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import type { Ref } from 'vue';

import { blank } from '@/lib/helpers';
import type { BalanceReloadProp, WalletStatus } from '@/types/app/wallet';

/** Funds are added in another tab (the link opens billing there), so coming back to a short balance reads it again. */
export const useBalanceReloadOnFocus = (
    reloadedProps: BalanceReloadProp[],
    shortWallet: Readonly<Ref<WalletStatus | null>>,
): void => {
    let reloading = false;

    const reloadBalance = (): void => {
        if (blank(shortWallet.value)) {
            return;
        }

        if (reloading) {
            return;
        }

        reloading = true;
        router.reload({
            only: reloadedProps,
            onFinish: () => {
                reloading = false;
            },
        });
    };

    useEventListener(window, 'focus', reloadBalance);
};
