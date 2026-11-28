import { http, HttpResponseError, type Page } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';

import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';

export const browserUserHeaders = (url: string): Record<string, string> => {
    if (new URL(url, window.location.href).origin !== window.location.origin) {
        return {};
    }

    const { auth } = usePage<SharedData>().props;

    return { 'X-TryPost-Browser-User': auth?.user?.id ?? 'guest' };
};

const reloadBrowserSession = (): void => {
    router.clearHistory();
    window.location.reload();
};

export const syncBrowserSession = (initialPage: Page): void => {
    http.onRequest((config) => {
        if (config.method === 'get') {
            return config;
        }

        return {
            ...config,
            headers: { ...config.headers, ...browserUserHeaders(config.url) },
        };
    });

    http.onError((error) => {
        if (
            error instanceof HttpResponseError &&
            error.response.headers['x-trypost-browser-user-changed'] === '1'
        ) {
            reloadBrowserSession();
        }
    });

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
