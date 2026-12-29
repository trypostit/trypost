import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { CannedResponse } from '@/types/app/canned-response';
import type { InboxPageProps } from '@/types/app/inbox';

type CreatedCannedResponse = {
    cannedResponse: CannedResponse;
    createdOverList: InboxPageProps['cannedResponses'];
};

/**
 * Canned responses created from a picker since the page's `cannedResponses` once
 * prop last came back. The server sends that prop again once the list
 * changes (a reply created, edited or deleted, another workspace), and the
 * new list then decides: a reply kept from before would come back after
 * being deleted elsewhere, or show in another workspace.
 */
const createdHere = ref<CreatedCannedResponse[]>([]);

export const useCannedResponses = () => {
    const page = usePage<
        SharedData & Pick<InboxPageProps, 'cannedResponses'>
    >();

    const fromPage = computed<CannedResponse[]>(() => {
        if (!filled(page.props.cannedResponses)) {
            return [];
        }

        return page.props.cannedResponses;
    });

    const cannedResponses = computed<CannedResponse[]>(() => {
        const known = new Set(
            fromPage.value.map((cannedResponse) => cannedResponse.id),
        );
        const created = createdHere.value
            .filter(
                (created) =>
                    created.createdOverList === page.props.cannedResponses,
            )
            .map((created) => created.cannedResponse)
            .filter((cannedResponse) => !known.has(cannedResponse.id));

        return [...created, ...fromPage.value];
    });

    const remember = (cannedResponse: CannedResponse): void => {
        createdHere.value = [
            {
                cannedResponse,
                createdOverList: page.props.cannedResponses,
            },
            ...createdHere.value.filter(
                (existing) => existing.cannedResponse.id !== cannedResponse.id,
            ),
        ];
    };

    return { cannedResponses, remember };
};
