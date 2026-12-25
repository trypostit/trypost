import { router, usePage, usePoll } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { computed, watch } from 'vue';

import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus, XPublishPrices } from '@/types/app/wallet';

const NO_TLDS: readonly string[] = [];

const SHORT_BALANCE_POLL_MS = 10_000;

/** Prices what is about to be sent to X (zero when nothing is) and gives the wallet back while its balance falls short of it. */
export const useXSendBalance = (
    costMicros: (prices: XPublishPrices, linkTlds: readonly string[]) => number,
) => {
    const page = usePage<SharedData>();

    const wallet = computed((): WalletStatus | null => {
        if (filled(page.props.walletStatus)) {
            return page.props.walletStatus;
        }

        return null;
    });

    const linkTlds = computed((): readonly string[] => {
        if (filled(page.props.xLinkTlds)) {
            return page.props.xLinkTlds;
        }

        return NO_TLDS;
    });

    const prices = computed((): XPublishPrices | null => {
        if (filled(page.props.xPublishPrices)) {
            return page.props.xPublishPrices;
        }

        return null;
    });

    const cost = computed((): number => {
        const current = prices.value;

        if (!filled(current)) {
            return 0;
        }

        return costMicros(current, linkTlds.value);
    });

    const shortWallet = computed((): WalletStatus | null => {
        const current = wallet.value;

        if (!filled(current)) {
            return null;
        }

        if (cost.value === 0) {
            return null;
        }

        if (cost.value <= current.balance_micros) {
            return null;
        }

        return current;
    });

    let reloadingBalance = false;

    /** The balance is topped up in another tab (the warning's link opens billing there), so coming back reads it again, and so does a poll while it is short. */
    const reloadBalance = (): void => {
        if (!filled(shortWallet.value)) {
            return;
        }

        if (reloadingBalance) {
            return;
        }

        reloadingBalance = true;
        router.reload({
            only: ['walletStatus'],
            onFinish: () => {
                reloadingBalance = false;
            },
        });
    };

    useEventListener(window, 'focus', reloadBalance);

    const balancePoll = usePoll(
        SHORT_BALANCE_POLL_MS,
        { only: ['walletStatus'] },
        { autoStart: false, mode: 'rest' },
    );

    watch(
        () => filled(shortWallet.value),
        (isShort) => {
            if (isShort) {
                balancePoll.start();

                return;
            }

            balancePoll.stop();
        },
        { immediate: true },
    );

    return { shortWallet, prices, linkTlds };
};
