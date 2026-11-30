import type { Page } from '@inertiajs/core';
import posthog from 'posthog-js';

import { filled } from '@/lib/helpers';

const apiKey = import.meta.env.VITE_POSTHOG_API_KEY as string | undefined;
const host = import.meta.env.VITE_POSTHOG_HOST as string | undefined;
const enabled = import.meta.env.VITE_POSTHOG_ENABLED === 'true';

let capturePath: string | null = null;
let initialized = false;

// Inertia can change the address before it finishes applying the next page.
const canCapture = (): boolean => capturePath === window.location.pathname;

const syncCapture = (allowed: boolean): void => {
    const wasAllowed = filled(capturePath);
    capturePath = allowed ? window.location.pathname : null;

    if (initialized && wasAllowed !== allowed) {
        posthog.set_config({ disable_session_recording: !allowed });
    }
};

const initializePostHog = (projectKey: string): void => {
    posthog.init(projectKey, {
        api_host: filled(host) ? host : 'https://us.i.posthog.com',
        ui_host: 'https://us.posthog.com',
        capture_pageview: false,
        capture_pageleave: true,
        before_send: (event) => {
            if (!canCapture()) {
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

    const allowed = page.props.postHogCapture === true;
    syncCapture(allowed);

    if (!allowed) {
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

/** A visit that replaces the current URL may finish without a navigate event. */
export const syncPostHogAfterVisit = (page: Page): void => {
    if (page.props.postHogCapture && canCapture()) {
        return;
    }

    syncPostHogContext(page);
};

/** Report pageviews explicitly because SDK pageview capture is disabled. */
export const capturePageview = (): void => {
    if (!canCapture()) {
        return;
    }

    posthog.capture('$pageview', { $current_url: window.location.href });
};

export default posthog;
