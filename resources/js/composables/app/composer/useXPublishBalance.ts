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
import type { WalletStatus } from '@/types/app/wallet';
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

    const replySegments = (account: ComposerAccount): XCostSegment[] => {
        if (!repliesEnabled(account)) {
            return [];
        }

        const meta = composition.resolvedDestination(account).meta;

        return threadRepliesOf(meta).map((reply) => ({
            text: plainText(reply.text),
            media: reply.media,
            poll: filled(reply.poll),
        }));
    };

    const segmentsOf = (account: ComposerAccount): XCostSegment[] => {
        const destination = composition.resolvedDestination(account);

        return [
            {
                text: plainText(destination.content),
                media: destination.media,
                poll: destination.content_type === ContentType.XPoll,
            },
            ...replySegments(account),
        ];
    };

    const costMicros = computed((): number =>
        accounts.value
            .filter((account) => account.platform === Platform.X)
            .reduce(
                (total, account) =>
                    total + xPostCostMicros(segmentsOf(account), linkTlds.value),
                0,
            ),
    );

    const balanceMicros = computed((): number => {
        if (filled(wallet.value)) {
            return wallet.value.balance_micros;
        }

        return 0;
    });

    const isShort = computed((): boolean => {
        if (blank(wallet.value)) {
            return false;
        }

        if (costMicros.value === 0) {
            return false;
        }

        return costMicros.value > balanceMicros.value;
    });

    const showsCost = computed((): boolean => {
        if (blank(wallet.value)) {
            return false;
        }

        return costMicros.value > 0;
    });

    /** The wallet the X card warns about, only while it cannot cover the post. */
    const shortWallet = computed((): WalletStatus | null => {
        if (!isShort.value) {
            return null;
        }

        return wallet.value;
    });

    return {
        wallet,
        costMicros,
        balanceMicros,
        isShort,
        showsCost,
        shortWallet,
    };
};
