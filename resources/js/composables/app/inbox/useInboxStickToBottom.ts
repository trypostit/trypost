import { useResizeObserver } from '@vueuse/core';
import { nextTick, onMounted, type ShallowRef } from 'vue';

import { filled } from '@/lib/helpers';

const NEAR_BOTTOM_PX = 80;

/**
 * The thread stays on its newest message while the reader is there: pictures
 * and previews that load after the first paint, or a message that arrives,
 * grow the list, and the composer growing or the window shrinking shorten the
 * pane; it follows both. Scrolling up to read older ones lets go.
 */
export const useInboxStickToBottom = (options: {
    scroller: Readonly<ShallowRef<HTMLElement | null>>;
    items: Readonly<ShallowRef<HTMLElement | null>>;
}) => {
    const { scroller, items } = options;
    let isPinnedToBottom = true;

    const isNearBottom = (): boolean => {
        const element = scroller.value;

        if (!filled(element)) {
            return true;
        }

        return (
            element.scrollHeight - element.scrollTop - element.clientHeight <
            NEAR_BOTTOM_PX
        );
    };

    const pinToBottom = (): void => {
        scroller.value?.scrollTo({ top: scroller.value.scrollHeight });
    };

    const updatePinnedToBottom = (): void => {
        isPinnedToBottom = isNearBottom();
    };

    const scrollToBottom = async (): Promise<void> => {
        isPinnedToBottom = true;
        await nextTick();
        pinToBottom();
    };

    useResizeObserver([scroller, items], () => {
        if (isPinnedToBottom) {
            pinToBottom();
        }
    });

    onMounted(scrollToBottom);

    return { updatePinnedToBottom, scrollToBottom };
};
