import { router, usePage } from '@inertiajs/vue3';

import { clearAllComposerAutosaves } from '@/composables/app/useComposerAutosave';
import posthog from '@/posthog';

export const useLogout = (): { clearSession: () => void } => {
    const page = usePage();

    const clearSession = (): void => {
        posthog.reset();
        clearAllComposerAutosaves(page.props.auth.user.id);
        router.flushAll();
    };

    return { clearSession };
};
