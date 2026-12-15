import { usePoll } from '@inertiajs/vue3';
import { useTimeoutFn } from '@vueuse/core';
import { onMounted, watch } from 'vue';

const POLL_INTERVAL_MS = 3000;

const POLL_WINDOW_MS = 60_000;

/** Stripe sends the owner back before its webhook credits the balance, so the page reads it again until it changes. */
export const useWalletTopUpReturn = (
    balance: () => string | null,
    returnedFromTopUp: boolean,
): void => {
    const balanceOnReturn = balance();
    const poll = usePoll(
        POLL_INTERVAL_MS,
        { only: ['wallet', 'walletStatus'] },
        { autoStart: false },
    );
    const giveUp = useTimeoutFn(poll.stop, POLL_WINDOW_MS, { immediate: false });

    onMounted(() => {
        if (!returnedFromTopUp) {
            return;
        }

        poll.start();
        giveUp.start();
    });

    watch(balance, (current) => {
        if (current === balanceOnReturn) {
            return;
        }

        poll.stop();
        giveUp.stop();
    });
};
