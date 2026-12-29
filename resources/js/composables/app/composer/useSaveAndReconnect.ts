import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { toast } from 'vue-sonner';

import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { connectUrl } from '@/lib/app/connectRoutes';
import { filled } from '@/lib/helpers';
import { edit as editPost } from '@/routes/app/posts';
import type { FlashData } from '@/types';
import type {
    ComposerAccount,
    SubmitPostComposition,
} from '@/types/app/post-composition';
import { PostStatus } from '@/types/post-status';

/** The channel to reconnect: its id and the network whose connect flow it uses. */
type ReconnectedAccount = Pick<ComposerAccount, 'id' | 'platform'>;

const createdPostIdOf = (
    flash: FlashData,
    account: ReconnectedAccount,
): string | undefined => {
    return flash.createdPosts?.find(
        (post) => post.social_account_id === account.id,
    )?.id;
};

/**
 * Saves the post as a draft, then reconnects its channel, so a post held back
 * by a permission the channel lacks (`PostComposerPermissionWarning`) is kept while
 * the user grants it, and the connection comes back to that draft: an edit
 * returns to this page with its `?edit=` (read before the save, which drops
 * it), a new post to the draft the save created for that channel (its
 * `createdPosts` flash). The save says it leaves the app, so the page does not
 * step back through history after it, which would cancel the visit to the
 * network's sign-in. Its partial response includes errors and, for an edit,
 * the details of a post finalized meanwhile. No deferred props load when the
 * sign-in stores its pending connection in the session. A network that
 * reconnects in place (Telegram's dialog; none of them gates a feature today)
 * has no sign-in to visit, so the post stays open in the composer instead. A
 * post waiting for approval never offers it (`PostComposerPermissionWarning`'s
 * `reconnectable`).
 */
export const useSaveAndReconnect = (submit: SubmitPostComposition) => {
    const { startConnect } = useNetworkConnect([]);

    return (account: ReconnectedAccount): void => {
        const thisPageUrl = connectUrl(account.platform, account.id);

        if (!filled(thisPageUrl)) {
            startConnect(account.platform, account.id);

            return;
        }

        let createdPostId: string | undefined;
        const stopListening = router.on('flash', (event) => {
            if (filled(createdPostId)) {
                return;
            }

            createdPostId = createdPostIdOf(event.detail.flash, account);
        });

        const reconnectUrl = (): string => {
            if (!filled(createdPostId)) {
                return thisPageUrl;
            }

            const draftUrl = connectUrl(
                account.platform,
                account.id,
                editPost.url(createdPostId),
            );

            if (!filled(draftUrl)) {
                return thisPageUrl;
            }

            return draftUrl;
        };

        const submitted = submit(
            PostStatus.Draft,
            () => {
                stopListening();
                window.location.assign(reconnectUrl());
            },
            true,
        );

        if (!submitted) {
            stopListening();
            toast.error(trans('posts.form.reconnect.blocked'), {
                testId: 'reconnect-blocked',
            });
        }
    };
};
