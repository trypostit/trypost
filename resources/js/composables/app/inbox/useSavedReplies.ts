import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import type { SavedReply } from '@/lib/app/savedReplies';
import { blank } from '@/lib/helpers';

type CreatedSavedReply = {
    savedReply: SavedReply;
    createdOverList: SavedReply[];
};

/**
 * Saved replies created from a picker since the page's `savedReplies` once
 * prop last came back. The server sends that prop again once the list
 * changes (a reply created, edited or deleted, another workspace), and the
 * new list then decides: a reply kept from before would come back after
 * being deleted elsewhere, or show in another workspace.
 */
const createdHere = ref<CreatedSavedReply[]>([]);

export const useSavedReplies = () => {
    const page = usePage();

    const fromPage = computed<SavedReply[]>(() => {
        if (blank(page.props.savedReplies)) {
            return [];
        }

        return page.props.savedReplies as SavedReply[];
    });

    const savedReplies = computed<SavedReply[]>(() => {
        const known = new Set(
            fromPage.value.map((savedReply) => savedReply.id),
        );
        const created = createdHere.value
            .filter(
                (created) =>
                    created.createdOverList === page.props.savedReplies,
            )
            .map((created) => created.savedReply)
            .filter((savedReply) => !known.has(savedReply.id));

        return [...created, ...fromPage.value];
    });

    const remember = (savedReply: SavedReply): void => {
        createdHere.value = [
            {
                savedReply,
                createdOverList: page.props.savedReplies as SavedReply[],
            },
            ...createdHere.value.filter(
                (existing) => existing.savedReply.id !== savedReply.id,
            ),
        ];
    };

    return { savedReplies, remember };
};
