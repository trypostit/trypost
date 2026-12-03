<script setup lang="ts">
import { Primitive, type PrimitiveProps } from 'reka-ui';
import { computed, onBeforeUnmount, ref, useSlots, watch } from 'vue';

import { filled } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const COPIED_DURATION_MS = 2000;

const props = withDefaults(
    defineProps<
        PrimitiveProps & {
            value: string;
            successMessage?: string;
        }
    >(),
    { as: 'button' },
);

const slots = useSlots();

const copied = ref(false);
let copiedTimeout: ReturnType<typeof setTimeout> | null = null;

const showsCopiedSlot = computed((): boolean => {
    if (!copied.value) {
        return false;
    }

    return filled(slots.copied);
});

const clearCopied = (): void => {
    if (copiedTimeout) {
        clearTimeout(copiedTimeout);
        copiedTimeout = null;
    }

    copied.value = false;
};

const copy = async (): Promise<void> => {
    const didCopy = await copyToClipboard(props.value, props.successMessage, {
        showSuccessToast: filled(props.successMessage),
    });

    if (!didCopy) {
        return;
    }

    clearCopied();
    copied.value = true;
    copiedTimeout = setTimeout(clearCopied, COPIED_DURATION_MS);
};

watch(() => props.value, clearCopied);

onBeforeUnmount(clearCopied);
</script>

<template>
    <slot v-if="showsCopiedSlot" name="copied" />
    <!-- Safari refuses the clipboard when the click moves the focus out of a text field, so the button never takes it. -->
    <Primitive
        v-else
        v-bind="$attrs"
        :as="as"
        :as-child="asChild"
        type="button"
        @mousedown.prevent
        @click="copy"
    >
        <slot :copied="copied" />
    </Primitive>
</template>
