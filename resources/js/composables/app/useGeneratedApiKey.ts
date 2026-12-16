import { usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import { filled } from '@/lib/helpers';

/** The key travels in Inertia's own flash, which stays out of the browser history: Back never shows it again. */
export const useGeneratedApiKey = () => {
    const page = usePage();
    const generatedKey = ref('');
    const generatedDialogOpen = ref(false);

    const showGeneratedKey = (token: string | undefined): void => {
        if (!filled(token)) {
            return;
        }

        generatedKey.value = token;
        generatedDialogOpen.value = true;
    };

    const onGeneratedDialogChange = (isOpen: boolean): void => {
        generatedDialogOpen.value = isOpen;

        if (!isOpen) {
            generatedKey.value = '';
        }
    };

    watch(
        () =>
            (page.flash as { plainToken?: string } | undefined)?.plainToken,
        showGeneratedKey,
        { immediate: true },
    );

    return { generatedKey, generatedDialogOpen, onGeneratedDialogChange };
};
