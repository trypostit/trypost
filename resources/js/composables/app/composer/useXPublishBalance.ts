import { router, usePage, usePoll } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { computed, type Ref, watch } from 'vue';

import type { usePostComposition } from '@/composables/app/composer/usePostComposition';
import { plainText } from '@/lib/app/plainText';
import { threadRepliesOf } from '@/lib/app/threadReplies';
import { type XCostSegment, xPostCostMicros } from '@/lib/app/xPostCost';
import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import { ContentType } from '@/types/app/content-type';
import type { ComposerAccount } from '@/types/app/post-composition';
import type { WalletStatus, XPublishPrices } from '@/types/app/wallet';
import { Platform } from '@/types/platform';

const NO_TLDS: readonly string[] = [];

const SHORT_BALANCE_POLL_MS = 10_000;

type ComposerDestinations = Pick<
    ReturnType<typeof usePostComposition>,
    'resolvedDestination'
>;

export const useXPublishBalance = (
    composition: ComposerDestinations,
    accounts: Ref<ComposerAccount[]>,
    repliesEnabled: (account: ComposerAccount) => boolean,
) => {
    const page = usePage<SharedData>();

    const wallet = computed((): WalletStatus | null => {
        if (filled(page.props.walletStatus)) {
            return page.props.walletStatus;
        }

        return null;
    });

    const linkTlds = computed((): readonly string[] => {
        if (filled(page.props.xLinkTlds)) {
            return page.props.xLinkTlds;
        }

        return NO_TLDS;
    });

    const prices = computed((): XPublishPrices | null => {
        if (filled(page.props.xPublishPrices)) {
            return page.props.xPublishPrices;
        }

        return null;
    });

    const replySegments = (account: ComposerAccount): XCostSegment[] => {
        if (!repliesEnabled(account)) {
            return [];
        }

        const meta = composition.resolvedDestination(account).meta;

        return threadRepliesOf(meta).map((reply) => ({
            text: plainText(reply.text),
            media: reply.media,
            isPoll: filled(reply.poll),
        }));
    };

    const segmentsOf = (account: ComposerAccount): XCostSegment[] => {
        const destination = composition.resolvedDestination(account);

        return [
            {
                text: plainText(destination.content),
                media: destination.media,
                isPoll: destination.content_type === ContentType.XPoll,
            },
            ...replySegments(account),
        ];
    };

    const costMicros = computed((): number => {
        const current = prices.value;

        if (!filled(current)) {
            return 0;
        }

        return accounts.value
            .filter((account) => account.platform === Platform.X)
            .reduce(
                (total, account) =>
                    total +
                    xPostCostMicros(segmentsOf(account), linkTlds.value, current),
                0,
            );
    });

    const shortWallet = computed((): WalletStatus | null => {
        const current = wallet.value;

        if (!filled(current)) {
            return null;
        }

        if (costMicros.value === 0) {
            return null;
        }

        if (costMicros.value <= current.balance_micros) {
            return null;
        }

        return current;
    });

    let reloadingBalance = false;

    /** The balance is topped up in another tab (the warning's link opens billing there), so coming back reads it again, and so does a poll while it is short. */
    const reloadBalance = (): void => {
        if (!filled(shortWallet.value)) {
            return;
        }

        if (reloadingBalance) {
            return;
        }

        reloadingBalance = true;
        router.reload({
            only: ['walletStatus'],
            onFinish: () => {
                reloadingBalance = false;
            },
        });
    };

    useEventListener(window, 'focus', reloadBalance);

    const balancePoll = usePoll(
        SHORT_BALANCE_POLL_MS,
        { only: ['walletStatus'] },
        { autoStart: false, mode: 'rest' },
    );

    watch(
        () => filled(shortWallet.value),
        (isShort) => {
            if (isShort) {
                balancePoll.start();

                return;
            }

            balancePoll.stop();
        },
        { immediate: true },
    );

    return {
        shortWallet,
    };
};
