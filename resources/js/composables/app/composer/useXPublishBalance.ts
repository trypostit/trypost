import type { Ref } from 'vue';

import type { usePostComposition } from '@/composables/app/composer/usePostComposition';
import { useXSendBalance } from '@/composables/app/useXSendBalance';
import { plainText } from '@/lib/app/plainText';
import { threadRepliesOf } from '@/lib/app/threadReplies';
import { type XCostSegment, xPostCostMicros } from '@/lib/app/xPostCost';
import { filled } from '@/lib/helpers';
import { ContentType } from '@/types/app/content-type';
import type { ComposerAccount } from '@/types/app/post-composition';
import type { XPublishPrices } from '@/types/app/wallet';
import { Platform } from '@/types/platform';

type ComposerDestinations = Pick<
    ReturnType<typeof usePostComposition>,
    'resolvedDestination'
>;

export const useXPublishBalance = (
    composition: ComposerDestinations,
    accounts: Ref<ComposerAccount[]>,
    repliesEnabled: (account: ComposerAccount) => boolean,
) => {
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

    const costMicros = (
        prices: XPublishPrices,
        linkTlds: readonly string[],
    ): number =>
        accounts.value
            .filter((account) => account.platform === Platform.X)
            .reduce(
                (total, account) =>
                    total +
                    xPostCostMicros(segmentsOf(account), linkTlds, prices),
                0,
            );

    const { shortWallet } = useXSendBalance(costMicros);

    return {
        shortWallet,
    };
};
