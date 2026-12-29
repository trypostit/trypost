import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import { isReviewOnly } from '@/lib/app/inbox/channels';
import {
    inboxViewUrl,
    rememberedPosts,
    rememberPosts,
    resetInboxFilters,
} from '@/lib/app/inbox/filters';
import { applyInboxFilters } from '@/lib/app/inbox/reload';
import { blank } from '@/lib/helpers';
import {
    type InboxChannel,
    type InboxFilters,
    type InboxPostsFilter,
    InboxTab,
    InboxView,
} from '@/types/app/inbox';

export const useInboxFilterChanges = (options: {
    view: () => InboxView;
    filters: () => InboxFilters;
    channels: () => InboxChannel[];
}) => {
    const isApplyingFilters = ref(false);

    watch(
        () => [options.view(), options.filters().posts] as const,
        ([view, posts]) => {
            if (view === InboxView.Post) {
                rememberPosts(posts);
            }
        },
        { immediate: true },
    );

    /** Coming back to Comments from Mentions or Messages always opens By post. */
    const isBackOnComments = (changed: InboxFilters): boolean => {
        if (changed.tab !== InboxTab.Comments) {
            return false;
        }

        return options.filters().tab !== InboxTab.Comments;
    };

    const opensReviewOnlyPosts = (
        view: InboxView,
        filters: InboxFilters,
    ): boolean => {
        if (view !== InboxView.Post) {
            return false;
        }

        if (blank(filters.channels)) {
            return false;
        }

        return isReviewOnly(options.channels(), filters.channels);
    };

    const applyFilters = (view: InboxView, filters: InboxFilters): void => {
        if (opensReviewOnlyPosts(view, filters)) {
            router.get(inboxViewUrl(InboxView.List, filters));

            return;
        }

        applyInboxFilters(view, filters, {
            onStart: () => {
                isApplyingFilters.value = true;
            },
            onFinish: () => {
                isApplyingFilters.value = false;
            },
        });
    };

    const changeFilters = (changed: InboxFilters): void => {
        if (isBackOnComments(changed)) {
            applyFilters(InboxView.Post, {
                ...changed,
                posts: rememberedPosts(),
            });

            return;
        }

        applyFilters(options.view(), changed);
    };

    const resetFilters = (): void => {
        changeFilters(resetInboxFilters(options.filters()));
    };

    const changePostsFilter = (posts: InboxPostsFilter): void => {
        changeFilters({ ...options.filters(), posts });
    };

    const busyClass = computed((): string => {
        if (isApplyingFilters.value) {
            return 'pointer-events-none opacity-60';
        }

        return '';
    });

    return {
        isApplyingFilters,
        busyClass,
        changeFilters,
        resetFilters,
        changePostsFilter,
    };
};
