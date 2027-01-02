import { router } from '@inertiajs/vue3';

import { clearAllComposerAutosaves } from '@/composables/app/useComposerAutosave';
import posthog from '@/posthog';

export const clearSession = (userId: string): void => {
    posthog.reset();
    clearAllComposerAutosaves(userId);
    router.flushAll();
};
