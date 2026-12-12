import type { Page } from '@inertiajs/core';
import posthog from 'posthog-js';

import { filled } from '@/lib/helpers';

const apiKey = import.meta.env.VITE_POSTHOG_API_KEY as string | undefined;
const host = import.meta.env.VITE_POSTHOG_HOST as string | undefined;
const projectKey = import.meta.env.VITE_POSTHOG_ENABLED === 'true' ? apiKey : undefined;

/** Whether the server lets PostHog see the current page (`tracking`, from `HandleInertiaRequests`). */
let tracking = false;
let initialized = false;

const initialize = (key: string): void => {
    posthog.init(key, {
        api_host: filled(host) ? host : 'https://us.i.posthog.com',
        ui_host: 'https://us.posthog.com',
        capture_pageview: false,
        capture_pageleave: true,
        before_send: (event) => {
            if (!tracking) {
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

/**
 * Follow the page's `tracking` flag. Called with each page before Inertia shows
 * it, so nothing of a page the server keeps private (the admin, the app seen as
 * someone else) is ever sent, not even the session recording.
 */
export const syncPostHogTracking = (page: Page): void => {
    if (!filled(projectKey)) {
        return;
    }

    tracking = page.props.tracking;

    if (tracking && !initialized) {
        initialize(projectKey);
    }

    if (initialized) {
        posthog.set_config({ disable_session_recording: !tracking });
    }
};

/** Update the person and account/workspace groups from Inertia's shared props. */
export const syncPostHogContext = (page: Page): void => {
    syncPostHogTracking(page);

    if (!tracking) {
        return;
    }

    const { auth, usage } = page.props;
    if (!filled(auth.user)) {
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
    if (!tracking) {
        return;
    }

    posthog.capture('$pageview', { $current_url: window.location.href });
};

export default posthog;
