import type { Page } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';

import { filled } from '@/lib/helpers';

const reloadBrowserSession = (): void => {
    router.clearHistory();
    window.location.reload();
};

export const syncBrowserSession = (initialPage: Page): void => {
    let channel: BroadcastChannel | undefined;

    if ('BroadcastChannel' in window) {
        channel = new BroadcastChannel('trypost.browser-session');
        channel.addEventListener('message', reloadBrowserSession);
    }

    if (initialPage.clearHistory) {
        channel?.postMessage(null);
    }

    router.on('finish', ({ detail: { visit } }) => {
        if (!visit.completed || visit.prefetch || !usePage().clearHistory) {
            return;
        }

        channel?.postMessage(null);

        // Partial responses can clear history while retaining authentication props from the previous page.
        if (filled(visit.only) || filled(visit.except) || filled(visit.reset)) {
            reloadBrowserSession();
        }
    });
};
