<script setup lang="ts">
import { computed, onMounted, useTemplateRef, watch } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxComposerPill from '@/components/app/inbox/InboxComposerPill.vue';
import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import InputError from '@/components/InputError.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxReplies } from '@/composables/app/inbox/useInboxReplies';
import { useXSendBalance } from '@/composables/app/useXSendBalance';
import { byteLength, characterCount, isBlankText } from '@/lib/app/characters';
import { containsXLink } from '@/lib/app/xLinks';
import { xCreatePriceMicros } from '@/lib/app/xPostCost';
import { blank, filled } from '@/lib/helpers';
import { currencyFromMicros } from '@/lib/money';
import type { InboxChannel, InboxMessage } from '@/types/app/inbox';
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
    move: [direction: -1 | 1];
}>();

const COUNTER_THRESHOLD = 0.9;

const { draftFor, updateDraft, isSending, errorFor, send } = useInboxReplies();

const { avatarSrc } = useAvatarFallback();

const pill = useTemplateRef<InstanceType<typeof InboxComposerPill>>('pill');

const username = computed(() => props.target.author.username ?? '');

const prefill = computed(() => {
    if (props.initialText) {
        return props.initialText;
    }

    if (props.channel?.prefills_mention && filled(username.value)) {
        return `@${username.value} `;
    }

    return '';
});

const text = computed({
    get: () => draftFor(props.target.id, prefill.value),
    set: (value: string) => updateDraft(props.target.id, value),
});

const maxLength = computed(() => props.channel?.max_reply_length ?? 0);
const countsBytes = computed(() => props.channel?.reply_length_unit === 'bytes');
const length = computed((): number => {
    if (countsBytes.value) {
        return byteLength(text.value);
    }

    return characterCount(text.value);
});
const isTooLong = computed((): boolean => {
    if (maxLength.value <= 0) {
        return false;
    }

    return length.value > maxLength.value;
});
const showsCounter = computed((): boolean => {
    if (maxLength.value <= 0) {
        return false;
    }

    return length.value >= Math.floor(maxLength.value * COUNTER_THRESHOLD);
});
const sending = computed(() => isSending(props.target.id));
const error = computed(() => errorFor(props.target.id));
/** Only the prefilled @mention is not a reply yet; a rejected review reply may go again as it is. */
const isOnlyMention = computed((): boolean => {
    if (filled(props.initialText) || blank(prefill.value)) {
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
const channelName = computed((): string => {
    if (!props.channel) {
        return '';
    }

    if (filled(props.channel.display_name)) {
        return props.channel.display_name;
    }

    return props.channel.username;
});

type Translate = (key: string, replacements?: Record<string, string>) => string;

const counterText = (translate: Translate): string | null => {
    if (!showsCounter.value) {
        return null;
    }

    if (countsBytes.value) {
        return translate('inbox.counter.bytes', { length: String(length.value), max: String(maxLength.value) });
    }

    return `${length.value}/${maxLength.value}`;
};

const isX = computed((): boolean => props.channel?.platform === Platform.X);

const replyCostMicros = (prices: XPublishPrices, linkTlds: readonly string[]): number => {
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
    if (!canSend.value || sending.value) {
        return;
    }

    send(props.target.id, prefill.value);
};

const handleKeydown = (event: KeyboardEvent): void => {
    const element = event.target as HTMLTextAreaElement;

    if (event.key === 'ArrowUp' && element.selectionStart === 0 && element.selectionEnd === 0) {
        event.preventDefault();
        emit('move', -1);

        return;
    }

    if (
        event.key === 'ArrowDown' &&
        element.selectionStart === element.value.length &&
        element.selectionEnd === element.value.length
    ) {
        event.preventDefault();
        emit('move', 1);
    }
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
            class="ms-10 flex min-w-0 items-center text-xs leading-[18px] text-muted-foreground max-md:text-sm max-md:leading-[21px]"
            data-testid="inbox-replying-to"
        >
            <span class="truncate">{{
                $t('inbox.reply.replying_to', { username: `@${username}` })
            }}</span>
        </p>
        <div class="flex min-w-0 items-end gap-3">
            <ChannelAvatar
                v-if="channel"
                :platform="channel.platform"
                :name="channelName"
                :src="avatarSrc(channel.avatar_url)"
                :size="28"
                :badge="false"
                :reserve-space="false"
                class="mb-[5px] shrink-0"
            />
            <InboxComposerPill
                ref="pill"
                v-model="text"
                :placeholder="$t('inbox.reply.placeholder')"
                :send-label="$t('inbox.reply.send')"
                :person="target.author"
                test-id-prefix="inbox-reply"
                :can-send="canSend"
                :sending="sending"
                :invalid="isInvalid"
                :counter="counterText($t)"
                :counter-invalid="isTooLong"
                @send="sendReply"
                @keydown="handleKeydown"
            />
        </div>
        <p
            v-if="replacesReply"
            class="ms-10 text-xs leading-[18px] text-muted-foreground"
            data-testid="inbox-review-replaces-reply"
        >
            {{ $t('inbox.review.replaces_reply') }}
        </p>
        <p
            v-if="linkPrice"
            class="ms-10 text-xs leading-[18px] text-muted-foreground"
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
        <InputError :message="error" class="ms-10" data-testid="inbox-reply-error" />
    </div>
</template>
