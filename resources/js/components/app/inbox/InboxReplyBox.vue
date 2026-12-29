<script setup lang="ts">
import { computed, onMounted, useTemplateRef, watch } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxComposerPill from '@/components/app/inbox/InboxComposerPill.vue';
import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import InputError from '@/components/InputError.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxReplies } from '@/composables/app/inbox/useInboxReplies';
import { useInboxTextLength } from '@/composables/app/inbox/useInboxTextLength';
import { useXSendBalance } from '@/composables/app/useXSendBalance';
import { isBlankText } from '@/lib/app/characters';
import { containsXLink } from '@/lib/app/xLinks';
import { xCreatePriceMicros } from '@/lib/app/xPostCost';
import { blank, filled, transform } from '@/lib/helpers';
import { currencyFromMicros } from '@/lib/money';
import { channelName } from '@/types/app/channel';
import {
    ListStep,
    type InboxChannel,
    type InboxMessage,
    type InboxTextLengthUnit,
} from '@/types/app/inbox';
import type { XPublishPrices } from '@/types/app/wallet';
import { Platform } from '@/types/platform';

const props = defineProps<{
    target: InboxMessage;
    channel: InboxChannel | null;
    autofocus?: boolean;
    replacesReply?: boolean;
    initialText?: string | null;
}>();

const emit = defineEmits<{
    moveReplyTarget: [direction: ListStep];
}>();

const { draftFor, updateDraft, isSending, errorFor, send } = useInboxReplies();

const { avatarSrc } = useAvatarFallback();

const pill = useTemplateRef<InstanceType<typeof InboxComposerPill>>('pill');

const username = computed(() => props.target.author.username ?? '');
const mentionHandle = computed((): string => `@${username.value}`);

const prefillsMention = computed((): boolean => {
    if (!filled(props.channel)) {
        return false;
    }

    if (!props.channel.replies.prefills_mention) {
        return false;
    }

    return filled(username.value);
});

const prefill = computed((): string => {
    if (filled(props.initialText)) {
        return props.initialText;
    }

    if (prefillsMention.value) {
        return `${mentionHandle.value} `;
    }

    return '';
});

const text = computed({
    get: () => draftFor(props.target.id, prefill.value),
    set: (value: string) => updateDraft(props.target.id, value),
});

const maxLength = computed((): number => {
    if (!filled(props.channel)) {
        return 0;
    }

    return props.channel.replies.max_length;
});

const lengthUnit = computed((): InboxTextLengthUnit | null => {
    if (!filled(props.channel)) {
        return null;
    }

    return props.channel.replies.unit;
});

const { isTooLong, counterText } = useInboxTextLength(
    text,
    maxLength,
    lengthUnit,
);
const sending = computed(() => isSending(props.target.id));
const error = computed(() => errorFor(props.target.id));
/** Only the prefilled @mention is not a reply yet; a rejected review reply may go again as it is. */
const isOnlyMention = computed((): boolean => {
    if (filled(props.initialText)) {
        return false;
    }

    if (blank(prefill.value)) {
        return false;
    }

    return text.value.trim() === prefill.value.trim();
});
const isInvalid = computed((): boolean => {
    if (filled(error.value)) {
        return true;
    }

    return isTooLong.value;
});
const channelDisplayName = computed((): string =>
    transform(props.channel, channelName, ''),
);

const isX = computed((): boolean => {
    if (!filled(props.channel)) {
        return false;
    }

    return props.channel.platform === Platform.X;
});

const replyCostMicros = (
    prices: XPublishPrices,
    linkTlds: readonly string[],
): number => {
    if (!isX.value) {
        return 0;
    }

    return xCreatePriceMicros(text.value, linkTlds, prices);
};

const { shortWallet, prices, linkTlds } = useXSendBalance(replyCostMicros);

const linkPrice = computed((): Record<string, string> | null => {
    const current = prices.value;

    if (!isX.value) {
        return null;
    }

    if (!filled(current)) {
        return null;
    }

    if (!containsXLink(text.value, linkTlds.value)) {
        return null;
    }

    return {
        price: currencyFromMicros(current.post_create_with_link_micros),
        plain: currencyFromMicros(current.post_create_micros),
    };
});

const canSend = computed((): boolean => {
    if (isBlankText(text.value)) {
        return false;
    }

    if (isOnlyMention.value) {
        return false;
    }

    if (isTooLong.value) {
        return false;
    }

    return !filled(shortWallet.value);
});

const focusEditor = (): void => {
    pill.value?.focusAtEnd();
};

onMounted(() => {
    if (props.autofocus) {
        focusEditor();
    }
});

watch(
    () => props.target.id,
    () => {
        if (props.autofocus) {
            focusEditor();
        }
    },
);

const sendReply = (): void => {
    if (!canSend.value) {
        return;
    }

    if (sending.value) {
        return;
    }

    send(props.target.id, prefill.value);
};

const isCaretAt = (element: HTMLTextAreaElement, position: number): boolean => {
    if (element.selectionStart !== position) {
        return false;
    }

    return element.selectionEnd === position;
};

const replyTargetStep = (
    event: KeyboardEvent,
    element: HTMLTextAreaElement | null,
): ListStep | null => {
    if (!filled(element)) {
        return null;
    }

    if (event.key === 'ArrowUp' && isCaretAt(element, 0)) {
        return ListStep.Previous;
    }

    if (event.key === 'ArrowDown' && isCaretAt(element, element.value.length)) {
        return ListStep.Next;
    }

    return null;
};

const handleKeydown = (
    event: KeyboardEvent,
    element: HTMLTextAreaElement | null,
): void => {
    const step = replyTargetStep(event, element);

    if (!filled(step)) {
        return;
    }

    event.preventDefault();
    emit('moveReplyTarget', step);
};
</script>

<template>
    <div
        class="flex min-w-0 flex-col gap-1.5"
        data-testid="inbox-reply-box"
        @click.stop
    >
        <p
            v-if="username"
            class="ms-10 flex min-w-0 items-center text-xs leading-4.5 text-muted-foreground max-md:text-sm max-md:leading-[21px]"
            data-testid="inbox-replying-to"
        >
            <span class="truncate">{{
                $t('inbox.reply.replying_to', { username: mentionHandle })
            }}</span>
        </p>
        <div class="flex min-w-0 items-end gap-3">
            <ChannelAvatar
                v-if="channel"
                :platform="channel.platform"
                :name="channelDisplayName"
                :src="avatarSrc(channel.avatar_url)"
                :size="28"
                :badge="false"
                :reserve-space="false"
                class="mb-1 shrink-0"
            />
            <InboxComposerPill
                ref="pill"
                v-model="text"
                :placeholder="$t('inbox.reply.placeholder')"
                :send-label="$t('inbox.reply.send')"
                :person="target.author"
                test-id-prefix="inbox-reply"
                :can-send="canSend"
                :is-sending="sending"
                :invalid="isInvalid"
                :counter="counterText($t)"
                :counter-invalid="isTooLong"
                @send="sendReply"
                @keydown="handleKeydown"
            />
        </div>
        <p
            v-if="replacesReply"
            class="ms-10 text-xs leading-4.5 text-muted-foreground"
            data-testid="inbox-review-replaces-reply"
        >
            {{ $t('inbox.review.replaces_reply') }}
        </p>
        <p
            v-if="linkPrice"
            class="ms-10 text-xs leading-4.5 text-muted-foreground"
            data-testid="inbox-reply-x-link-price"
        >
            {{ $t('inbox.reply.x_link_price', linkPrice) }}
        </p>
        <XBalanceWarning
            v-if="shortWallet"
            class="ms-10"
            :wallet="shortWallet"
            message-group="inbox.x_balance"
            test-id-prefix="inbox-reply-x-balance"
            data-testid="inbox-reply-x-balance-warning"
        />
        <InputError
            :message="error"
            class="ms-10"
            data-testid="inbox-reply-error"
        />
    </div>
</template>
