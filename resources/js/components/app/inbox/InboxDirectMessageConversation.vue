<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import {
    IconArrowLeft,
    IconCircleCheck,
    IconCircleCheckFilled,
    IconClock,
    IconExternalLink,
} from '@tabler/icons-vue';
import { useMediaQuery, useResizeObserver } from '@vueuse/core';
import { computed, nextTick, onMounted, useTemplateRef } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxDirectBubble from '@/components/app/inbox/InboxDirectBubble.vue';
import InboxDirectComposer from '@/components/app/inbox/InboxDirectComposer.vue';
import InboxReplyReconnect from '@/components/app/inbox/InboxReplyReconnect.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useHasPassed } from '@/composables/app/inbox/useHasPassed';
import { useInboxReplies } from '@/composables/app/inbox/useInboxReplies';
import { useInboxResolutions } from '@/composables/app/inbox/useInboxResolutions';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import dayjs from '@/dayjs';
import { endsRun, startsRun } from '@/lib/app/inbox/directMessages';
import { byCreatedAt, isInbound } from '@/lib/app/inbox/threads';
import { safeHref } from '@/lib/app/safeHref';
import { blank, filled } from '@/lib/helpers';
import {
    InboxResolveScope,
    type InboxChannel,
    type InboxDirectConversation,
    type InboxDirectMessage,
} from '@/types/app/inbox';

const props = defineProps<{
    conversation: InboxDirectConversation;
    messages: InboxDirectMessage[];
    channel: InboxChannel | null;
    canReply: boolean;
}>();

const emit = defineEmits<{
    back: [];
}>();

const scroller = useTemplateRef<HTMLElement>('scroller');
const items = useTemplateRef<HTMLElement>('items');

const { retry, isSending, errorFor } = useInboxReplies();
const { avatarSrc } = useAvatarFallback();
const { resolveMany, toggleResolved, isPending } = useInboxResolutions();

const platform = computed(() => props.conversation.channel.platform);
const networkLabel = computed(() => getPlatformLabel(platform.value));
const subjectUrl = computed(() => safeHref(props.conversation.subject.url));

const participantName = computed((): string => {
    const participant = props.conversation.participant;

    if (filled(participant.name)) {
        return participant.name;
    }

    if (filled(participant.username)) {
        return participant.username;
    }

    return networkLabel.value;
});

const channelHandle = computed((): string | null => {
    if (!filled(props.channel)) {
        return '';
    }

    if (filled(props.channel.username)) {
        return `@${props.channel.username}`;
    }

    return props.channel.display_name;
});

const participantHandle = computed((): string => {
    if (filled(props.conversation.participant.username)) {
        return `@${props.conversation.participant.username}`;
    }

    return participantName.value;
});

/** The server pages newest first; the thread reads oldest first. */
const messagesOldestFirst = computed(() =>
    [...props.messages].sort(
        (a, b) => byCreatedAt(a, b) || a.id.localeCompare(b.id),
    ),
);

const messageDay = (message: InboxDirectMessage): string => {
    if (filled(message.platform_created_at)) {
        return date.formatDate(message.platform_created_at);
    }

    return '';
};

interface MessageDay {
    day: string;
    messages: InboxDirectMessage[];
}

const messagesByDay = computed((): MessageDay[] => {
    const groups: MessageDay[] = [];

    for (const message of messagesOldestFirst.value) {
        const day = messageDay(message);
        const last = groups.at(-1);

        if (last?.day === day) {
            last.messages.push(message);

            continue;
        }

        groups.push({ day, messages: [message] });
    }

    return groups;
});

const latestInboundMessage = computed((): InboxDirectMessage | undefined =>
    messagesOldestFirst.value.findLast(isInbound),
);

/** The conversation reads as resolved only when its newest inbound message was, so Undo reopens the one the reader sees last. */
const resolvedInbound = computed((): InboxDirectMessage | null => {
    const message = latestInboundMessage.value;

    if (!filled(message)) {
        return null;
    }

    if (blank(message.resolved_at)) {
        return null;
    }

    return message;
});

const isResolved = computed((): boolean => {
    if (props.conversation.open_count !== 0) {
        return false;
    }

    return filled(resolvedInbound.value);
});

const resolvePendingKey = computed((): string => {
    if (filled(resolvedInbound.value)) {
        return resolvedInbound.value.id;
    }

    return `bulk-${InboxResolveScope.Conversation}`;
});

const resolveLabelKey = computed((): string => {
    if (isResolved.value) {
        return 'inbox.direct_messages.unresolve';
    }

    return 'inbox.direct_messages.resolve';
});

const resolveButtonKey = computed((): string => {
    if (isResolved.value) {
        return 'inbox.message.resolved';
    }

    return 'inbox.message.resolve';
});

const resolvedAttribute = computed((): string => String(isResolved.value));

const toggleResolvedState = (): void => {
    if (!isResolved.value) {
        resolveMany(InboxResolveScope.Conversation, {
            conversationId: props.conversation.id,
        });

        return;
    }

    if (filled(resolvedInbound.value)) {
        toggleResolved(resolvedInbound.value);
    }
};

const showsResolveLabel = useMediaQuery('(min-width: 768px)');

/** Closed means the network's time to answer ran out (or the person never wrote); unavailable means the channel cannot send messages at all. */
type ReplyWindowState = 'none' | 'open' | 'closed' | 'unavailable';

const openReplyWindowState = computed((): ReplyWindowState => {
    if (filled(props.conversation.reply_window_ends_at)) {
        return 'open';
    }

    return 'none';
});

const channelCanSendMessages = computed((): boolean => {
    if (!filled(props.channel)) {
        return false;
    }

    if (!props.channel.is_connected) {
        return false;
    }

    if (!filled(props.channel.direct_messages)) {
        return false;
    }

    return props.channel.direct_messages.has_access;
});

const hasReplyWindowEnded = useHasPassed(
    () => props.conversation.reply_window_ends_at,
);

/** The server decides when the page loads; a window that runs out while the conversation is open closes here too. */
const canSendMessage = computed((): boolean => {
    if (hasReplyWindowEnded.value) {
        return false;
    }

    return props.conversation.can_send_message;
});

const replyWindowState = computed((): ReplyWindowState => {
    if (canSendMessage.value) {
        return openReplyWindowState.value;
    }

    if (channelCanSendMessages.value) {
        return 'closed';
    }

    return 'unavailable';
});

const isWindowClosed = computed(() => replyWindowState.value === 'closed');
const isWindowOpen = computed(() => replyWindowState.value === 'open');
const showsComposer = computed(() => replyWindowState.value !== 'unavailable');

/** A channel that cannot send messages is fixed by reconnecting it, with access to messages. */
const reconnectChannel = computed((): InboxChannel | null => {
    if (replyWindowState.value !== 'unavailable') {
        return null;
    }

    return props.channel;
});

/** The bar shows only when it holds something: the composer, why the window closed or how to fix the channel. */
const showsComposerBar = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    if (replyWindowState.value !== 'unavailable') {
        return true;
    }

    return filled(reconnectChannel.value);
});

const DEFAULT_WINDOW_HOURS = 24;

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

type Translate = (key: string, replacements?: Record<string, string>) => string;
type TranslateChoice = (
    key: string,
    count: number,
    replacements?: Record<string, string>,
) => string;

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

const canRetryMessage = (message: InboxDirectMessage): boolean => {
    if (!props.canReply) {
        return false;
    }

    if (!canSendMessage.value) {
        return false;
    }

    return message.can_retry;
};

const retryMessage = (message: InboxDirectMessage): void => {
    retry(message.id);
};

const goBack = (): void => {
    emit('back');
};

const NEAR_BOTTOM_PX = 80;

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

/**
 * The thread stays on its newest message while the reader is there: pictures
 * and previews that load after the first paint, or a message that arrives,
 * grow the list, and the composer growing or the window shrinking shorten the
 * pane; it follows both. Scrolling up to read older ones lets go.
 */
let isPinnedToBottom = true;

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
</script>

<template>
    <div class="flex min-h-0 min-w-0 flex-1 flex-col md:py-4 md:ps-5 md:pe-8">
        <div
            class="flex min-h-0 w-full min-w-0 flex-1 flex-col md:overflow-hidden md:rounded-xl md:border md:border-border-strong"
            data-testid="inbox-direct-message-thread"
        >
            <div
                class="flex h-16 min-w-0 shrink-0 items-center gap-3 border-b border-border-strong max-md:mx-4 md:px-4"
                data-testid="inbox-direct-message-header"
            >
                <Button
                    variant="ghost"
                    size="icon"
                    class="-ms-2 shrink-0 md:hidden"
                    :aria-label="$t('inbox.direct_messages.back')"
                    data-testid="inbox-back"
                    @click="goBack"
                >
                    <IconArrowLeft class="size-4 rtl:-scale-x-100" />
                </Button>
                <ChannelAvatar
                    :platform="platform"
                    :name="participantName"
                    :src="avatarSrc(conversation.participant.avatar_url)"
                    :size="40"
                    :reserve-space="false"
                    ring="card"
                />
                <div class="flex min-w-0 flex-1 flex-col">
                    <span
                        class="truncate text-base leading-6 font-emphasis text-foreground"
                        data-testid="inbox-direct-message-participant"
                        >{{ participantName }}</span
                    >
                    <span
                        class="flex min-w-0 items-center gap-1.5 text-sm leading-5 text-muted-foreground"
                    >
                        <span
                            v-if="conversation.participant.username"
                            class="truncate"
                            >@{{ conversation.participant.username }}</span
                        >
                        <template v-if="channelHandle">
                            <span
                                v-if="conversation.participant.username"
                                class="shrink-0"
                                aria-hidden="true"
                                >·</span
                            >
                            <span
                                class="truncate text-xs"
                                data-testid="inbox-direct-message-via"
                                >{{
                                    $t('inbox.direct_messages.via_channel', {
                                        channel: channelHandle,
                                    })
                                }}</span
                            >
                        </template>
                    </span>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    <InboxTooltip
                        v-if="canReply"
                        :label="$t(resolveLabelKey)"
                        :disabled="showsResolveLabel"
                    >
                        <Button
                            variant="outline"
                            class="max-md:size-9 max-md:px-0"
                            :class="{ 'text-success-text': isResolved }"
                            :loading="isPending(resolvePendingKey)"
                            :aria-label="$t(resolveLabelKey)"
                            :data-resolved="resolvedAttribute"
                            data-testid="inbox-direct-message-resolve"
                            @click="toggleResolvedState"
                        >
                            <IconCircleCheckFilled
                                v-if="isResolved"
                                class="size-4"
                            />
                            <IconCircleCheck
                                v-else
                                class="size-4 text-muted-foreground"
                            />
                            <span class="max-md:sr-only">{{
                                $t(resolveButtonKey)
                            }}</span>
                        </Button>
                    </InboxTooltip>
                    <InboxTooltip
                        v-if="subjectUrl"
                        :label="
                            $t('inbox.message.open_on', {
                                network: networkLabel,
                            })
                        "
                    >
                        <Button
                            as="a"
                            :href="subjectUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            variant="outline"
                            class="max-md:size-9 max-md:px-0"
                            :aria-label="
                                $t('inbox.message.open_on', {
                                    network: networkLabel,
                                })
                            "
                            data-testid="inbox-direct-message-open"
                        >
                            <IconExternalLink class="size-4" />
                            <span class="max-md:sr-only">{{
                                $t('inbox.message.open_on', {
                                    network: networkLabel,
                                })
                            }}</span>
                        </Button>
                    </InboxTooltip>
                </div>
            </div>

            <div
                ref="scroller"
                class="min-h-0 w-full flex-1 overflow-y-auto overscroll-contain"
                data-testid="inbox-direct-message-messages"
                @scroll.passive="updatePinnedToBottom"
            >
                <InfiniteScroll
                    data="directMessages"
                    items-element="#inbox-direct-message-message-items"
                    :params="{ data: { open_conversation: conversation.id } }"
                    reverse
                    preserve-url
                >
                    <div
                        id="inbox-direct-message-message-items"
                        ref="items"
                        class="flex flex-col px-4 pb-4"
                    >
                        <template
                            v-for="group in messagesByDay"
                            :key="group.day"
                        >
                            <p
                                class="mt-6 mb-2 text-center text-xs leading-4.5 font-medium text-muted-foreground"
                                role="separator"
                            >
                                {{ group.day }}
                            </p>
                            <InboxDirectBubble
                                v-for="(message, index) in group.messages"
                                :key="message.id"
                                :message="message"
                                :starts-run="startsRun(group.messages, index)"
                                :ends-run="endsRun(group.messages, index)"
                                :platform="conversation.channel.platform"
                                :participant-name="participantName"
                                :can-retry="canRetryMessage(message)"
                                :retrying="isSending(message.id)"
                                :retry-error="errorFor(message.id)"
                                @retry="retryMessage"
                            />
                        </template>
                    </div>
                    <template #next="{ loading }">
                        <TableLoadMore v-if="loading" />
                    </template>
                </InfiniteScroll>
            </div>

            <div
                v-if="showsComposerBar"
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
                                person: participantHandle,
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
                            <IconClock
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                $t('inbox.direct_messages.window_open', {
                                    time: date.formatMonthDayTime(
                                        conversation.reply_window_ends_at,
                                    ),
                                })
                            }}
                        </p>
                    </InboxTooltip>
                    <InboxDirectComposer
                        :conversation="conversation"
                        :channel="channel"
                        @sent="scrollToBottom"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
