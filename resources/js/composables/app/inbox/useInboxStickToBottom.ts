import { useEventListener, useResizeObserver } from '@vueuse/core';
import { nextTick, onMounted, type ShallowRef } from 'vue';

import { filled } from '@/lib/helpers';

const NEAR_BOTTOM_PX = 80;

const READER_SCROLL_EVENTS = ['wheel', 'touchmove', 'keydown', 'pointerdown'];

/**
 * The thread stays on its newest message while the reader is there: pictures
 * and previews that load after the first paint, or a message that arrives,
 * grow the list, and the composer growing or the window shrinking shorten the
 * pane; it follows both. Scrolling up to read older ones lets go.
 *
 * Only the reader's own scrolling lets go, so nothing moves the thread before
 * the reader touches it (a wheel, a touch, a key, the scrollbar): the infinite
 * scroll asks for older messages while the top is still on screen and keeps
 * its place when they land, which would otherwise read as the reader leaving
 * the bottom. The browser also fires the scroll event of our own jump to the
 * bottom on a later frame, after the pane may have got shorter (the window
 * resized), so a scroll event that finds the thread where it was last put is
 * not the reader's and keeps it held.
 */
export const useInboxStickToBottom = (options: {
    scroller: Readonly<ShallowRef<HTMLElement | null>>;
    items: Readonly<ShallowRef<HTMLElement | null>>;
}) => {
    const { scroller, items } = options;
    let isPinnedToBottom = true;
    let lastScrollTop = 0;
    let hasReaderScrolled = false;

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
        const element = scroller.value;

        if (!filled(element)) {
            return;
        }

        element.scrollTo({ top: element.scrollHeight });
        lastScrollTop = element.scrollTop;
    };

    const updatePinnedToBottom = (): void => {
        const element = scroller.value;

        if (!filled(element)) {
            return;
        }

        if (!hasReaderScrolled) {
            return;
        }

        if (element.scrollTop === lastScrollTop) {
            return;
        }

        lastScrollTop = element.scrollTop;
        isPinnedToBottom = isNearBottom();
    };

    const scrollToBottom = async (): Promise<void> => {
        isPinnedToBottom = true;
        await nextTick();
        pinToBottom();
    };

    const markReaderScrolled = (): void => {
        hasReaderScrolled = true;
    };

    useEventListener(scroller, READER_SCROLL_EVENTS, markReaderScrolled, {
        passive: true,
    });

    useResizeObserver([scroller, items], () => {
        if (isPinnedToBottom) {
            pinToBottom();
        }
    });

    onMounted(scrollToBottom);

    return { updatePinnedToBottom, scrollToBottom };
};
