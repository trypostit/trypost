<script setup lang="ts">
import {
    IconArrowLeft,
    IconCircleCheck,
    IconCircleCheckFilled,
    IconExternalLink,
} from '@tabler/icons-vue';
import { useMediaQuery } from '@vueuse/core';
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxResolutions } from '@/composables/app/inbox/useInboxResolutions';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { inboxChannelLabel } from '@/lib/app/inbox/channels';
import { participantName } from '@/lib/app/inbox/directMessages';
import { isInbound } from '@/lib/app/inbox/threads';
import { safeHref } from '@/lib/app/safeHref';
import { blank, filled, transform } from '@/lib/helpers';
import {
    InboxResolveScope,
    type InboxChannel,
    type InboxDirectConversation,
    type InboxDirectMessage,
} from '@/types/app/inbox';
import type { Translate } from '@/types/translate';

const props = defineProps<{
    conversation: InboxDirectConversation;
    messagesOldestFirst: InboxDirectMessage[];
    channel: InboxChannel | null;
    canReply: boolean;
}>();

const emit = defineEmits<{
    back: [];
}>();

const { avatarSrc } = useAvatarFallback();
const { resolveMany, toggleResolved, isPending, isBulkPending } =
    useInboxResolutions();

const platform = computed(() => props.conversation.channel.platform);
const networkLabel = computed(() => getPlatformLabel(platform.value));
const subjectUrl = computed(() => safeHref(props.conversation.subject.url));

const shownParticipantName = computed((): string =>
    participantName(props.conversation),
);

const channelLabel = computed((): string | null =>
    transform(props.channel, inboxChannelLabel, null),
);

const latestInboundMessage = computed((): InboxDirectMessage | undefined =>
    props.messagesOldestFirst.findLast(isInbound),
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

const isResolvePending = computed((): boolean => {
    if (filled(resolvedInbound.value)) {
        return isPending(resolvedInbound.value.id);
    }

    return isBulkPending(InboxResolveScope.Conversation);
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

const goBack = (): void => {
    emit('back');
};

const openOnLabel = (translate: Translate): string =>
    translate('inbox.message.open_on', { network: networkLabel.value });
</script>

<template>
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
            :name="shownParticipantName"
            :src="avatarSrc(conversation.participant.avatar_url)"
            :size="40"
            :reserve-space="false"
            ring="card"
        />
        <div class="flex min-w-0 flex-1 flex-col">
            <span
                class="truncate text-base leading-6 font-emphasis text-foreground"
                data-testid="inbox-direct-message-participant"
                >{{ shownParticipantName }}</span
            >
            <span
                class="flex min-w-0 items-center gap-1.5 text-sm leading-5 text-muted-foreground"
            >
                <span v-if="conversation.participant.username" class="truncate"
                    >@{{ conversation.participant.username }}</span
                >
                <template v-if="channelLabel">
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
                                channel: channelLabel,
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
                    :loading="isResolvePending"
                    :aria-label="$t(resolveLabelKey)"
                    :data-resolved="resolvedAttribute"
                    data-testid="inbox-direct-message-resolve"
                    @click="toggleResolvedState"
                >
                    <IconCircleCheckFilled v-if="isResolved" class="size-4" />
                    <IconCircleCheck
                        v-else
                        class="size-4 text-muted-foreground"
                    />
                    <span class="max-md:sr-only">{{
                        $t(resolveButtonKey)
                    }}</span>
                </Button>
            </InboxTooltip>
            <InboxTooltip v-if="subjectUrl" :label="openOnLabel($t)">
                <Button
                    as="a"
                    :href="subjectUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    variant="outline"
                    class="max-md:size-9 max-md:px-0"
                    :aria-label="openOnLabel($t)"
                    data-testid="inbox-direct-message-open"
                >
                    <IconExternalLink class="size-4" />
                    <span class="max-md:sr-only">{{ openOnLabel($t) }}</span>
                </Button>
            </InboxTooltip>
        </div>
    </div>
</template>
