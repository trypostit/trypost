import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import type { Ref } from 'vue';

import { blank } from '@/lib/helpers';
import type { BalanceReloadProp, WalletStatus } from '@/types/app/wallet';

let queuedProps: BalanceReloadProp[] = [];
let isReloading = false;

const reloadQueuedProps = (): void => {
    isReloading = true;
    router.reload({
        only: [...new Set(queuedProps)],
        onFinish: () => {
            isReloading = false;
        },
    });
    queuedProps = [];
};

/**
 * Every notice on the page hears the same focus, so their props are gathered
 * and read again in one request.
 */
const queueReload = (reloadedProps: BalanceReloadProp[]): void => {
    if (isReloading) {
        return;
    }

    if (blank(queuedProps)) {
        queueMicrotask(reloadQueuedProps);
    }

    queuedProps = [...queuedProps, ...reloadedProps];
};

/** Funds are added in another tab (the link opens billing there), so coming back to a short balance reads it again. */
export const useBalanceReloadOnFocus = (
    reloadedProps: BalanceReloadProp[],
    shortWallet: Readonly<Ref<WalletStatus | null>>,
): void => {
    const reloadBalance = (): void => {
        if (blank(shortWallet.value)) {
            return;
        }

        queueReload(reloadedProps);
    };

    useEventListener(window, 'focus', reloadBalance);
};
