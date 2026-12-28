<script setup lang="ts">
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxComposerPill from '@/components/app/inbox/InboxComposerPill.vue';
import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import InputError from '@/components/InputError.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxDirectMessages } from '@/composables/app/inbox/useInboxDirectMessages';
import { useInboxTextLength } from '@/composables/app/inbox/useInboxTextLength';
import { useXSendBalance } from '@/composables/app/useXSendBalance';
import { isBlankText } from '@/lib/app/characters';
import { filled } from '@/lib/helpers';
import type {
    InboxChannel,
    InboxChannelDirectMessages,
    InboxDirectConversation,
    InboxTextLengthUnit,
} from '@/types/app/inbox';
import type { XPublishPrices } from '@/types/app/wallet';
import { Platform } from '@/types/platform';

const props = defineProps<{
    conversation: InboxDirectConversation;
    channel: InboxChannel | null;
}>();

const emit = defineEmits<{
    sent: [];
}>();

const { draftFor, updateDraft, isSending, errorFor, send } =
    useInboxDirectMessages();

const { avatarSrc } = useAvatarFallback();

/** A Mastodon message is a private mention, so it starts with the person's handle. */
const prefill = computed((): string => {
    const username = props.conversation.participant.username;

    if (
        props.conversation.channel.platform === Platform.Mastodon &&
        filled(username)
    ) {
        return `@${username} `;
    }

    return '';
});

const text = computed({
    get: () => draftFor(props.conversation.id, prefill.value),
    set: (value: string) => updateDraft(props.conversation.id, value),
});

const directMessages = computed((): InboxChannelDirectMessages | null => {
    if (!filled(props.channel)) {
        return null;
    }

    return props.channel.direct_messages;
});

const maxLength = computed((): number => {
    if (!filled(directMessages.value)) {
        return 0;
    }

    return directMessages.value.max_length;
});

const lengthUnit = computed((): InboxTextLengthUnit | null => {
    if (!filled(directMessages.value)) {
        return null;
    }

    return directMessages.value.unit;
});

const { isTooLong, counterText } = useInboxTextLength(
    text,
    maxLength,
    lengthUnit,
);
const sending = computed(() => isSending(props.conversation.id));
const error = computed(() => errorFor(props.conversation.id));
const isInvalid = computed((): boolean => {
    if (filled(error.value)) {
        return true;
    }

    return isTooLong.value;
});
const channelName = computed((): string => {
    if (!filled(props.channel)) {
        return '';
    }

    if (filled(props.channel.display_name)) {
        return props.channel.display_name;
    }

    return props.channel.username;
});

const messageCostMicros = (prices: XPublishPrices): number => {
    if (props.conversation.channel.platform !== Platform.X) {
        return 0;
    }

    return prices.direct_message_create_micros;
};

const { shortWallet } = useXSendBalance(messageCostMicros);

const canSend = computed((): boolean => {
    if (isBlankText(text.value)) {
        return false;
    }

    if (text.value.trim() === prefill.value.trim()) {
        return false;
    }

    if (isTooLong.value) {
        return false;
    }

    return !filled(shortWallet.value);
});

const notifySent = (): void => {
    emit('sent');
};

const sendMessage = (): void => {
    if (!canSend.value || sending.value) {
        return;
    }

    send(props.conversation.id, prefill.value, notifySent);
};
</script>

<template>
    <div
        class="flex min-w-0 flex-col gap-1.5"
        data-testid="inbox-direct-message-composer"
    >
        <div class="flex min-w-0 items-end gap-3">
            <ChannelAvatar
                v-if="channel"
                :platform="channel.platform"
                :name="channelName"
                :src="avatarSrc(channel.avatar_url)"
                :size="28"
                :badge="false"
                :reserve-space="false"
                class="mb-1 shrink-0"
            />
            <InboxComposerPill
                v-model="text"
                :placeholder="$t('inbox.direct_messages.placeholder')"
                :send-label="$t('inbox.direct_messages.send')"
                :person="conversation.participant"
                test-id-prefix="inbox-direct-message"
                :can-send="canSend"
                :is-sending="sending"
                :invalid="isInvalid"
                :counter="counterText($t)"
                :counter-invalid="isTooLong"
                max-height-class="max-h-[min(15rem,30dvh)]"
                @send="sendMessage"
            />
        </div>
        <XBalanceWarning
            v-if="shortWallet"
            class="ms-10"
            :wallet="shortWallet"
            message-group="inbox.x_balance"
            test-id-prefix="inbox-direct-message-x-balance"
            data-testid="inbox-direct-message-x-balance-warning"
        />
        <InputError
            :message="error"
            class="ms-10"
            data-testid="inbox-direct-message-error"
        />
    </div>
</template>
