import { computed, type Ref, ref } from 'vue';

import { type InboxCommentThread, isInbound } from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import { type InboxMessage, ListStep } from '@/types/app/inbox';

const isOpenInbound = (message: InboxMessage): boolean => {
    if (!isInbound(message)) {
        return false;
    }

    return message.is_open;
};

/** The comment the reply box answers: the one the user picked while it is loaded, else the first open one. */
export const useInboxReplyTarget = (threads: Ref<InboxCommentThread[]>) => {
    const chosenTargetId = ref<string | null>(null);

    const hasChosenTarget = computed(() => filled(chosenTargetId.value));

    const openComments = computed(() =>
        threads.value.flatMap((thread) =>
            thread.messages.filter(isOpenInbound),
        ),
    );

    const isLoaded = (messageId: string): boolean =>
        threads.value.some((thread) =>
            thread.messages.some((message) => message.id === messageId),
        );

    const replyTargetId = computed((): string | null => {
        const chosen = chosenTargetId.value;

        if (filled(chosen) && isLoaded(chosen)) {
            return chosen;
        }

        return openComments.value[0]?.id ?? null;
    });

    const chooseReplyTarget = (message: InboxMessage): void => {
        chosenTargetId.value = message.id;
    };

    const nextTargetIndex = (
        list: InboxMessage[],
        direction: ListStep,
    ): number => {
        const current = list.findIndex(
            (message) => message.id === replyTargetId.value,
        );

        if (current === -1) {
            return 0;
        }

        return current + direction;
    };

    const moveTarget = (direction: ListStep): void => {
        const list = openComments.value;
        const next = list[nextTargetIndex(list, direction)];

        if (filled(next)) {
            chooseReplyTarget(next);
        }
    };

    return { replyTargetId, hasChosenTarget, chooseReplyTarget, moveTarget };
};
