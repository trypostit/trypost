import type { Page } from '@inertiajs/core';
import posthog from 'posthog-js';

import { filled } from '@/lib/helpers';
import { index as adminUsersIndex } from '@/routes/admin/users';

const apiKey = import.meta.env.VITE_POSTHOG_API_KEY as string | undefined;
const host = import.meta.env.VITE_POSTHOG_HOST as string | undefined;
const enabled = import.meta.env.VITE_POSTHOG_ENABLED === 'true';

let capturePaused = false;
let initialized = false;

const isPrivatePage = (page: Page): boolean => {
    if (page.component.startsWith('admin/')) {
        return true;
    }

    return page.props.impersonating === true;
};

const syncCapture = (page: Page): void => {
    const paused = isPrivatePage(page);

    if (paused === capturePaused) {
        return;
    }

    capturePaused = paused;

    if (initialized) {
        posthog.set_config({ disable_session_recording: paused });
    }
};

const initializePostHog = (projectKey: string): void => {
    const usersUrl = new URL(adminUsersIndex.url(), window.location.origin);
    const adminDirectory = new URL('.', usersUrl).pathname;
    const adminRoot = adminDirectory.slice(0, -1);

    posthog.init(projectKey, {
        api_host: filled(host) ? host : 'https://us.i.posthog.com',
        ui_host: 'https://us.posthog.com',
        capture_pageview: false,
        capture_pageleave: true,
        before_send: (event) => {
            if (capturePaused) {
                return null;
            }

            // The browser URL can change before Inertia updates the capture state.
            const { pathname } = window.location;
            if (pathname === adminRoot || pathname.startsWith(adminDirectory)) {
                return null;
            }

            return event;
        },
        cross_subdomain_cookie: true,
        enable_recording_console_log: true,
        session_recording: {
            maskAllInputs: true,
            maskTextSelector: '.ph-no-capture',
        },
    });

    initialized = true;
};

/** Update the person and account/workspace groups from Inertia's shared props. */
export const syncPostHogContext = (page: Page): void => {
    if (!enabled || !filled(apiKey)) {
        return;
    }

    syncCapture(page);

    if (capturePaused) {
        return;
    }

    if (!initialized) {
        initializePostHog(apiKey);
    }

    const { auth, usage } = page.props;
    if (!filled(auth?.user)) {
        return;
    }

    const { user, account, currentWorkspace } = auth;
    posthog.identify(user.id, {
        $email: user.email,
        $name: user.name,
    });

    if (filled(account)) {
        posthog.group('account', account.id, {
            name: account.name,
            workspaces_count: usage?.workspaceCount,
            social_accounts_count: usage?.socialAccountCount,
            members_count: usage?.memberCount,
            posts_count: usage?.postCount,
        });
    }

    if (filled(currentWorkspace)) {
        posthog.group('workspace', currentWorkspace.id, {
            name: currentWorkspace.name,
            account_id: account?.id,
        });
    }
};

/** Report pageviews explicitly because SDK pageview capture is disabled. */
export const capturePageview = (): void => {
    if (!initialized || capturePaused) {
        return;
    }

    posthog.capture('$pageview', { $current_url: window.location.href });
};

export default posthog;
