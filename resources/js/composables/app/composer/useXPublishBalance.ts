import { usePage } from '@inertiajs/vue3';
import { computed, type Ref } from 'vue';

import type { usePostComposition } from '@/composables/app/composer/usePostComposition';
import { plainText } from '@/lib/app/plainText';
import { threadRepliesOf } from '@/lib/app/threadReplies';
import { type XCostSegment, xPostCostMicros } from '@/lib/app/xPostCost';
import { blank, filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import { ContentType } from '@/types/app/content-type';
import type { ComposerAccount } from '@/types/app/post-composition';
import type { WalletStatus, XPublishPrices } from '@/types/app/wallet';
import { Platform } from '@/types/platform';

type ComposerCards = Pick<
    ReturnType<typeof usePostComposition>,
    'resolvedDestination'
>;

/**
 * What publishing the composer's X posts costs, priced as the publisher
 * charges it (`XPublishCost`), against the balance every page shares. Only
 * publishing now needs the balance at once: a scheduled post is charged when
 * it goes out, so funds or an auto top-up may still arrive.
 */
export const useXPublishBalance = (
    composition: ComposerCards,
    accounts: Ref<ComposerAccount[]>,
    repliesEnabled: (account: ComposerAccount) => boolean,
) => {
    const page = usePage<SharedData>();

    const wallet = computed(
        (): WalletStatus | null => page.props.walletStatus ?? null,
    );

    const linkTlds = computed(
        (): ReadonlySet<string> => new Set(page.props.xLinkTlds ?? []),
    );

    const prices = computed(
        (): XPublishPrices | null => page.props.xPublishPrices ?? null,
    );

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

    const isBalanceShort = computed((): boolean => {
        const current = wallet.value;

        if (!filled(current)) {
            return false;
        }

        if (costMicros.value === 0) {
            return false;
        }

        return costMicros.value > current.balance_micros;
    });

    const showsCost = computed((): boolean => {
        if (blank(wallet.value)) {
            return false;
        }

        return costMicros.value > 0;
    });

    const walletShortOfCost = computed((): WalletStatus | null => {
        if (!isBalanceShort.value) {
            return null;
        }

        return wallet.value;
    });

    return {
        costMicros,
        isBalanceShort,
        showsCost,
        walletShortOfCost,
    };
};
