<script setup lang="ts">
import {
    IconArrowUp,
    IconClipboardText,
    IconLoader2,
    IconMoodSmile,
} from '@tabler/icons-vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';

import CannedResponsePicker from '@/components/app/inbox/CannedResponsePicker.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import EmojiPicker from '@/components/app/posts/EmojiPicker.vue';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupButton,
} from '@/components/ui/input-group';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { insertAtSelection } from '@/lib/app/cannedResponses';
import { filled } from '@/lib/helpers';
import type { CannedResponsePerson } from '@/types/app/canned-response';

const props = withDefaults(
    defineProps<{
        placeholder: string;
        sendLabel: string;
        person: CannedResponsePerson;
        testIdPrefix: string;
        canSend: boolean;
        isSending: boolean;
        invalid?: boolean;
        counter?: string | null;
        counterInvalid?: boolean;
        maxHeightClass?: string;
    }>(),
    {
        invalid: false,
        counter: null,
        counterInvalid: false,
        maxHeightClass: 'max-h-40',
    },
);

const emit = defineEmits<{
    send: [];
    keydown: [event: KeyboardEvent, textarea: HTMLTextAreaElement | null];
}>();

const text = defineModel<string>({ required: true });

const textarea = useTemplateRef<HTMLTextAreaElement>('textarea');
const isEmojiPickerOpen = ref(false);
const pendingCaret = ref<number | null>(null);

const isSendDisabled = computed((): boolean => {
    if (props.isSending) {
        return true;
    }

    return !props.canSend;
});

const counterClass = computed((): string => {
    if (props.counterInvalid) {
        return 'text-destructive-text';
    }

    return 'text-muted-foreground';
});

const ariaInvalid = computed((): 'true' | undefined => {
    if (props.invalid) {
        return 'true';
    }

    return undefined;
});

const ariaBusy = computed((): 'true' | undefined => {
    if (props.isSending) {
        return 'true';
    }

    return undefined;
});

const sendText = (): void => {
    if (!isSendDisabled.value) {
        emit('send');
    }
};

const isSendKey = (event: KeyboardEvent): boolean => {
    if (event.key !== 'Enter') {
        return false;
    }

    if (event.shiftKey) {
        return false;
    }

    return !event.isComposing;
};

const handleKeydown = (event: KeyboardEvent): void => {
    if (isSendKey(event)) {
        event.preventDefault();
        sendText();

        return;
    }

    emit('keydown', event, textarea.value);
};

const placeCaret = (caret: number): void => {
    nextTick(() => {
        const element = textarea.value;

        if (!filled(element)) {
            return;
        }

        element.focus();
        element.setSelectionRange(caret, caret);
    });
};

const focusAtEnd = async (): Promise<void> => {
    await nextTick();
    placeCaret(textarea.value?.value.length ?? 0);
};

const insertText = (insertion: string): number => {
    const result = insertAtSelection(text.value, insertion, textarea.value);

    text.value = result.text;

    return result.caret;
};

const selectEmoji = (emoji: string): void => {
    const caret = insertText(emoji);

    isEmojiPickerOpen.value = false;
    placeCaret(caret);
};

const insertCannedResponse = (content: string): void => {
    pendingCaret.value = insertText(content);
};

const focusAfterCannedResponse = (): void => {
    placeCaret(pendingCaret.value ?? text.value.length);
    pendingCaret.value = null;
};

defineExpose({ focusAtEnd });
</script>

<template>
    <InputGroup
        class="min-w-0 flex-1 items-end rounded-2xl border border-input bg-muted shadow-none transition-colors hover:border-border-strong has-[[data-slot=input-group-control]:focus-visible]:bg-card"
        :class="{ 'border-destructive hover:border-destructive': invalid }"
        :data-testid="`${testIdPrefix}-composer`"
    >
        <textarea
            ref="textarea"
            v-model="text"
            rows="1"
            data-slot="input-group-control"
            class="block [field-sizing:content] min-h-0 w-full min-w-0 flex-1 resize-none bg-transparent py-2 ps-4 text-sm leading-5 text-foreground outline-none placeholder:text-muted-foreground max-md:text-base max-md:leading-6"
            :class="maxHeightClass"
            :placeholder="placeholder"
            :aria-label="placeholder"
            :aria-invalid="ariaInvalid"
            :data-testid="`${testIdPrefix}-input`"
            @keydown="handleKeydown"
        />
        <InputGroupAddon
            align="inline-end"
            class="gap-1 pb-1.5"
            :data-testid="`${testIdPrefix}-footer`"
        >
            <span
                v-if="counter"
                class="me-1 text-xs tabular-nums"
                :class="counterClass"
                :data-testid="`${testIdPrefix}-counter`"
                >{{ counter }}</span
            >
            <InboxTooltip :label="$t('inbox.reply.emoji')" wraps-trigger>
                <Popover v-model:open="isEmojiPickerOpen">
                    <PopoverTrigger as-child>
                        <InputGroupButton
                            size="icon-xs"
                            class="rounded-full text-muted-foreground hover:text-foreground"
                            :aria-label="$t('inbox.reply.emoji')"
                            :data-testid="`${testIdPrefix}-emoji`"
                        >
                            <IconMoodSmile class="size-4" />
                        </InputGroupButton>
                    </PopoverTrigger>
                    <PopoverContent class="w-auto p-0" align="end">
                        <EmojiPicker @select="selectEmoji" />
                    </PopoverContent>
                </Popover>
            </InboxTooltip>
            <InboxTooltip
                :label="$t('canned_responses.picker.open')"
                wraps-trigger
            >
                <CannedResponsePicker
                    :person="person"
                    :test-id-prefix="`${testIdPrefix}-canned-responses`"
                    @insert="insertCannedResponse"
                    @restore-focus="focusAfterCannedResponse"
                >
                    <template #trigger="{ label }">
                        <InputGroupButton
                            size="icon-xs"
                            class="rounded-full text-muted-foreground hover:text-foreground"
                            :aria-label="label"
                            :data-testid="`${testIdPrefix}-canned-responses`"
                        >
                            <IconClipboardText class="size-4" />
                        </InputGroupButton>
                    </template>
                </CannedResponsePicker>
            </InboxTooltip>
            <InboxTooltip :label="sendLabel" wraps-trigger>
                <InputGroupButton
                    variant="default"
                    size="icon-xs"
                    class="me-0.5 rounded-full disabled:bg-transparent disabled:text-muted-foreground disabled:opacity-100 dark:disabled:bg-transparent dark:disabled:text-muted-foreground"
                    :disabled="isSendDisabled"
                    :aria-label="sendLabel"
                    :aria-busy="ariaBusy"
                    :data-testid="`${testIdPrefix}-send`"
                    @click="sendText"
                >
                    <IconLoader2
                        v-if="isSending"
                        class="size-3.5 animate-spin"
                    />
                    <IconArrowUp v-else class="size-3.5" />
                </InputGroupButton>
            </InboxTooltip>
        </InputGroupAddon>
    </InputGroup>
</template>
