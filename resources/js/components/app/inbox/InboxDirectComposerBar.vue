<script setup lang="ts">
import { IconClock } from '@tabler/icons-vue';
import { computed } from 'vue';

import InboxDirectComposer from '@/components/app/inbox/InboxDirectComposer.vue';
import InboxReplyReconnect from '@/components/app/inbox/InboxReplyReconnect.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { useInboxReplyWindow } from '@/composables/app/inbox/useInboxReplyWindow';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import dayjs from '@/dayjs';
import { participantHandle } from '@/lib/app/inbox/directMessages';
import { blank } from '@/lib/helpers';
import {
    type InboxChannel,
    type InboxDirectConversation,
    InboxReplyWindowState,
} from '@/types/app/inbox';
import type { Translate, TranslateChoice } from '@/types/translate';

const props = defineProps<{
    conversation: InboxDirectConversation;
    channel: InboxChannel | null;
}>();

const emit = defineEmits<{
    sent: [];
}>();

const DEFAULT_WINDOW_HOURS = 24;

const { replyWindowState, showsComposer, reconnectChannel } =
    useInboxReplyWindow({
        conversation: () => props.conversation,
        channel: () => props.channel,
    });

const networkLabel = computed(() =>
    getPlatformLabel(props.conversation.channel.platform),
);

const shownParticipantHandle = computed((): string =>
    participantHandle(props.conversation),
);

const isWindowClosed = computed(
    () => replyWindowState.value === InboxReplyWindowState.Closed,
);

const isWindowOpen = computed(
    () => replyWindowState.value === InboxReplyWindowState.Open,
);

const windowHours = computed((): number => {
    const { last_inbound_at: lastInboundAt, reply_window_ends_at: endsAt } =
        props.conversation;

    if (blank(lastInboundAt)) {
        return DEFAULT_WINDOW_HOURS;
    }

    if (blank(endsAt)) {
        return DEFAULT_WINDOW_HOURS;
    }

    return dayjs(endsAt).diff(dayjs(lastInboundAt), 'hour');
});

const windowEndsAtLabel = computed((): string =>
    date.formatMonthDayTime(props.conversation.reply_window_ends_at),
);

const windowCopy = (
    key: string,
    translate: Translate,
    translateChoice: TranslateChoice,
): string => {
    const window = translateChoice(
        'inbox.errors.window_hours',
        windowHours.value,
        { count: String(windowHours.value) },
    );

    return translate(key, { network: networkLabel.value, window });
};

const notifySent = (): void => {
    emit('sent');
};
</script>

<template>
    <div
        class="flex max-h-[40%] shrink-0 flex-col gap-2 overflow-y-auto border-t border-border-strong py-4 max-md:mx-4 max-md:pb-[max(1rem,env(safe-area-inset-bottom))] md:px-4"
        data-testid="inbox-direct-message-composer-bar"
    >
        <div
            v-if="isWindowClosed"
            class="flex flex-col gap-1"
            data-testid="inbox-direct-message-window"
            data-state="closed"
        >
            <p class="text-sm font-medium text-foreground">
                {{
                    $t('inbox.direct_messages.window_closed_title', {
                        person: shownParticipantHandle,
                    })
                }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    windowCopy(
                        'inbox.direct_messages.window_closed_description',
                        $t,
                        $tChoice,
                    )
                }}
            </p>
        </div>
        <InboxReplyReconnect
            v-else-if="reconnectChannel"
            :channel="reconnectChannel"
        />
        <template v-else-if="showsComposer">
            <InboxTooltip
                v-if="isWindowOpen"
                :label="
                    windowCopy(
                        'inbox.direct_messages.window_tooltip',
                        $t,
                        $tChoice,
                    )
                "
                side="top"
            >
                <p
                    class="ms-10 inline-flex w-fit items-center gap-1 text-xs leading-4.5 text-muted-foreground"
                    tabindex="0"
                    data-testid="inbox-direct-message-window"
                    data-state="open"
                >
                    <IconClock class="size-3.5 shrink-0" aria-hidden="true" />
                    {{
                        $t('inbox.direct_messages.window_open', {
                            time: windowEndsAtLabel,
                        })
                    }}
                </p>
            </InboxTooltip>
            <InboxDirectComposer
                :conversation="conversation"
                :channel="channel"
                @sent="notifySent"
            />
        </template>
    </div>
</template>
