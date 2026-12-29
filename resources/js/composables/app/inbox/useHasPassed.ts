import { onBeforeUnmount, ref, watch, type Ref } from 'vue';

import dayjs from '@/dayjs';
import { blank } from '@/lib/helpers';

/** The longest delay a browser timer holds; a later instant is checked again when it fires. */
const MAX_TIMER_MS = 2_147_483_647;

export const useHasPassed = (instant: () => string | null): Ref<boolean> => {
    const hasPassed = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const follow = (at: string | null): void => {
        clearTimeout(timer);
        hasPassed.value = false;

        if (blank(at)) {
            return;
        }

        const remaining = dayjs(at).diff(dayjs());

        if (remaining <= 0) {
            hasPassed.value = true;

            return;
        }

        timer = setTimeout(() => follow(at), Math.min(remaining, MAX_TIMER_MS));
    };

    watch(instant, follow, { immediate: true });
    onBeforeUnmount(() => clearTimeout(timer));

    return hasPassed;
};
