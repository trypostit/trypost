import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { inject, type InjectionKey, type Ref } from 'vue';
import { toast } from 'vue-sonner';

import { update as updatePostLabels } from '@/actions/App/Http/Controllers/App/PostLabelController';
import { update as updatePostSchedule } from '@/actions/App/Http/Controllers/App/PostScheduleController';
import { openPostComposer } from '@/composables/app/useGlobalPostComposer';
import { postPermalink } from '@/lib/app/postNetwork';
import { filled } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';
import type { SidebarChannel } from '@/types/app/channel';
import type { ComposerInitialChannel } from '@/types/app/post-composition';
import type {
    PostCard,
    PostCardLabel,
    PostScheduleAction,
} from '@/types/app/publish';

export const deletePostCardKey: InjectionKey<(post: PostCard) => void> =
    Symbol('deletePostCard');

export const editPostCardUrlKey: InjectionKey<(post: PostCard) => string> =
    Symbol('editPostCardUrl');

export const postCardLabelsKey: InjectionKey<Readonly<Ref<PostCardLabel[]>>> =
    Symbol('postCardLabels');

export interface PostCardReload {
    only: string[];
    reset: string[];
}

/** What a List card's action that changes the post's status (approve, reject, take back, retry) reloads. */
export const POST_CARD_STATUS_RELOAD: PostCardReload = {
    only: ['posts', 'counts', 'queue', 'hasData'],
    reset: ['posts'],
};

/** What a List card's label change reloads. */
export const POST_CARD_LABELS_RELOAD: PostCardReload = {
    only: ['posts', 'queue'],
    reset: ['posts'],
};

/** The props a card action reloads, when the page lists its posts under other props than `posts`. */
export const postCardReloadKey: InjectionKey<() => PostCardReload> =
    Symbol('postCardReload');

/** The reload a page asks its card actions for (the board's columns); none on the List, which does a full visit. */
export const usePageReload = (): (() => Partial<PostCardReload>) =>
    inject(postCardReloadKey, () => ({}));

/** The reload a card action sends: the page's own when it provides one, else the List's. */
export const usePostCardReload = (
    fallback: PostCardReload,
): (() => PostCardReload) => inject(postCardReloadKey, () => fallback);

export const toastFirstError = (errors: Record<string, string>): void => {
    const message = Object.values(errors)[0];

    if (message) {
        toast.error(message);
    }
};

export const schedulePostCard = (
    postId: string,
    action: PostScheduleAction,
    options: {
        only?: string[];
        reset?: string[];
        onStart?: () => void;
        onFinish?: () => void;
    } = {},
): void => {
    router.put(
        updatePostSchedule.url(postId),
        { action },
        {
            ...options,
            preserveScroll: true,
            onError: toastFirstError,
        },
    );
};

const duplicatedChannel = (post: PostCard): ComposerInitialChannel | undefined => {
    if (!filled(post.social_account_id)) {
        return undefined;
    }

    if (!filled(post.content_type)) {
        return undefined;
    }

    return {
        social_account_id: post.social_account_id,
        content_type: post.content_type,
        meta: post.meta ?? {},
    };
};

/** Opens the new-post composer filled from the card, on the card's channel with its post type and settings. */
export const duplicatePostCard = (post: PostCard): void => {
    openPostComposer({
        draft: {
            content: post.content ?? '',
            media: post.media ?? [],
            scheduled_at: null,
            label_ids: post.labels.map((label) => label.id),
            channel: duplicatedChannel(post),
        },
    });
};

/** Opens the composer with the sent post's link and every channel of the workspace. */
export const sharePostCardLink = (post: PostCard): void => {
    const permalink = postPermalink(post);

    if (!filled(permalink)) return;

    const channels = (usePage().props.channels as SidebarChannel[] | undefined) ?? [];

    openPostComposer({
        socialAccountIds: channels.map((channel) => channel.id),
        draft: {
            content: permalink,
            media: [],
            scheduled_at: null,
            label_ids: [],
        },
    });
};

export const copyPostCardLink = (post: PostCard): void => {
    const permalink = postPermalink(post);

    if (filled(permalink)) {
        void copyToClipboard(permalink, undefined, {
            showSuccessToast: false,
        });
    }
};

export const syncPostCardLabels = (
    postId: string,
    labelIds: string[],
    rollback: () => void,
    reload: PostCardReload = POST_CARD_LABELS_RELOAD,
): void => {
    const fail = (): void => {
        rollback();
        toast.error(trans('posts.publish.actions.edit_labels_failed'), {
            testId: 'post-labels-error-toast',
        });
    };

    router.patch(
        updatePostLabels.url(postId),
        { labels: labelIds },
        {
            preserveScroll: true,
            preserveState: true,
            ...reload,
            onError: fail,
            onHttpException: () => {
                fail();

                return false;
            },
        },
    );
};
