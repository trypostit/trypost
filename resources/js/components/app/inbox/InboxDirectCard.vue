<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import {
    directMessagePreviewKey,
    isOnlyLink,
} from '@/lib/app/inbox/directMessages';
import { isOutbound } from '@/lib/app/inbox/threads';
import { blank, filled, transform } from '@/lib/helpers';
import type { InboxDirectConversation } from '@/types/app/inbox';

const props = defineProps<{
    conversation: InboxDirectConversation;
    selected: boolean;
}>();

const emit = defineEmits<{
    select: [conversation: InboxDirectConversation];
}>();

const { avatarSrc } = useAvatarFallback();

const platform = computed(() => props.conversation.channel.platform ?? '');

const participantName = computed((): string => {
    const participant = props.conversation.participant;

    if (filled(participant.name)) {
        return participant.name;
    }

    if (filled(participant.username)) {
        return participant.username;
    }

    return getPlatformLabel(platform.value);
});

const isAnswered = computed(() => props.conversation.open_count === 0);

const lastMessage = computed(() => props.conversation.last_message ?? null);

const isOwnLastMessage = computed(() =>
    transform(lastMessage.value, isOutbound, false),
);

/** An unsent message never shows what it said, and a lone link is named instead. */
const previewBody = computed(() => {
    const message = lastMessage.value;

    if (
        !message ||
        blank(message.body) ||
        message.removed_at ||
        isOnlyLink(message.body)
    ) {
        return null;
    }

    return message.body;
});

const previewKey = computed((): string => {
    if (lastMessage.value) {
        return directMessagePreviewKey(
            lastMessage.value,
            props.conversation.channel.platform,
        );
    }

    return 'inbox.direct_messages.attachment';
});

const cardClass = computed((): string => {
    if (props.selected) {
        return 'border-primary-text';
    }

    return 'border-border-strong hover:bg-accent/40';
});

const ariaCurrent = computed((): 'true' | undefined => {
    if (props.selected) {
        return 'true';
    }

    return undefined;
});

const textClass = computed((): string => {
    if (isAnswered.value) {
        return 'text-muted-foreground';
    }

    return 'text-foreground';
});

const countClass = computed((): string => {
    if (props.selected) {
        return 'bg-primary-subtle text-primary-text';
    }

    return 'bg-secondary text-foreground';
});

type Translate = (key: string, replacements?: Record<string, string>) => string;

const previewContent = (translate: Translate): string => {
    if (filled(previewBody.value)) {
        return previewBody.value;
    }

    return translate(previewKey.value);
};

const previewText = (translate: Translate): string => {
    const text = previewContent(translate);

    if (isOwnLastMessage.value) {
        return translate('inbox.direct_messages.you', { text });
    }

    return text;
};

const selectCard = (): void => {
    emit('select', props.conversation);
};
</script>

<template>
    <button
        type="button"
        class="flex w-full flex-col gap-2 rounded-lg border bg-card px-3 py-2 text-start transition-control focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
        :class="cardClass"
        :aria-current="ariaCurrent"
        :data-testid="`inbox-direct-message-card-${conversation.id}`"
        @click="selectCard"
    >
        <span class="flex h-4 w-full min-w-0 items-center gap-1">
            <PlatformLogo
                v-if="platform"
                :platform="platform"
                :size="16"
                class="rounded-md"
                :class="{ 'opacity-60 grayscale': isAnswered }"
            />
            <span
                class="truncate text-xs leading-3 font-medium max-md:text-sm max-md:leading-3.5"
                :class="textClass"
                >{{ conversation.channel.username }}</span
            >
        </span>

        <span class="flex w-full min-w-0 items-center gap-2">
            <ChannelAvatar
                :platform="platform"
                :name="participantName"
                :src="avatarSrc(conversation.participant.avatar_url)"
                :size="32"
                :badge="false"
                :reserve-space="false"
                ring="card"
                :class="{ 'opacity-60': isAnswered }"
            />
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="flex min-w-0 items-center gap-2">
                    <span
                        class="min-w-0 flex-1 truncate text-sm font-emphasis max-md:text-base max-md:leading-6"
                        :class="textClass"
                        data-testid="inbox-direct-message-card-name"
                        >{{ participantName }}</span
                    >
                    <span
                        v-if="conversation.last_message_at"
                        class="shrink-0 text-xs leading-4.5 text-muted-foreground"
                        >{{
                            date.diffForHumans(conversation.last_message_at)
                        }}</span
                    >
                </span>
                <span class="flex min-w-0 items-center gap-2">
                    <span
                        class="min-w-0 flex-1 truncate text-sm text-muted-foreground max-md:text-base max-md:leading-6"
                        data-testid="inbox-direct-message-card-preview"
                    >
                        <template v-if="lastMessage">{{
                            previewText($t)
                        }}</template>
                    </span>
                    <IconCheck
                        v-if="isAnswered"
                        class="size-3 shrink-0 text-muted-foreground"
                        :aria-label="$t('inbox.direct_messages.all_answered')"
                        data-testid="inbox-direct-message-card-answered"
                    />
                    <span
                        v-else
                        class="inline-flex h-4.5 min-w-4.5 shrink-0 items-center justify-center rounded-full px-1 text-xs font-medium tabular-nums max-md:text-sm"
                        :class="countClass"
                        :aria-label="
                            $tChoice(
                                'inbox.direct_messages.open_count',
                                conversation.open_count,
                                {
                                    count: String(conversation.open_count),
                                },
                            )
                        "
                        data-testid="inbox-direct-message-card-count"
                        >{{ conversation.open_count }}</span
                    >
                </span>
            </span>
        </span>
    </button>
</template>
