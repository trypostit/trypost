import { onBeforeUnmount, ref, watch, type Ref } from 'vue';

import { filled } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';

const COPIED_DURATION_MS = 2000;

export const useCopyToClipboard = (
    value: () => string | undefined,
    successMessage: () => string | undefined,
): { copied: Ref<boolean>; copy: () => Promise<void> } => {
    const copied = ref(false);
    let copiedTimeout: ReturnType<typeof setTimeout> | null = null;

    const reset = (): void => {
        if (copiedTimeout) {
            clearTimeout(copiedTimeout);
            copiedTimeout = null;
        }

        copied.value = false;
    };

    const copy = async (): Promise<void> => {
        const text = value();

        if (!filled(text)) {
            return;
        }

        const didCopy = await copyToClipboard(text, successMessage(), {
            showSuccessToast: filled(successMessage()),
        });

        if (!didCopy) {
            return;
        }

        reset();
        copied.value = true;
        copiedTimeout = setTimeout(reset, COPIED_DURATION_MS);
    };

    watch(value, reset);

    onBeforeUnmount(reset);

    return { copied, copy };
};
