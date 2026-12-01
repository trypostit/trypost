import { router } from '@inertiajs/vue3';

/**
 * Open a page's tab: the server reads `?tab=` and sends it back as the `tab`
 * prop, along with `only` (the props that depend on it). The tab shows at once
 * and goes back if the visit fails.
 */
export const openTab = (url: string, tab: string, only: string[] = []): void => {
    router.get(
        url,
        { tab },
        {
            only: ['tab', ...only],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            optimistic: () => ({ tab }),
        },
    );
};
