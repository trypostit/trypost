import { router, usePage } from '@inertiajs/vue3';
import { type Ref, shallowRef } from 'vue';

import { filled } from '@/lib/helpers';

interface UrlTabBase<Tab extends string> {
    tabs: readonly Tab[];
    param?: string;
}

/**
 * A tab kept in the URL. `url` gives the page's own address for a query (the
 * first tab sends the parameter as null, which leaves it out); `onSelect` is for
 * a tab that reloads data and builds its own visit.
 */
type UrlTabOptions<Tab extends string> = UrlTabBase<Tab> &
    ({ url: (query: Record<string, string | null>) => string } | { onSelect: (tab: Tab) => void });

export const useUrlTab = <Tab extends string>(
    options: UrlTabOptions<Tab>,
): { tab: Ref<Tab>; selectTab: (value: Tab) => void } => {
    const { tabs, param = 'tab' } = options;
    const [fallback] = tabs;
    const page = usePage();

    const fromUrl = (): Tab => {
        const value = new URL(page.url, window.location.origin).searchParams.get(param);
        const known = tabs.find((tab) => tab === value);

        if (filled(known)) {
            return known;
        }

        return fallback;
    };

    const tab: Ref<Tab> = shallowRef(fromUrl());

    const queryFor = (value: Tab): Record<string, string | null> => {
        if (value === fallback) {
            return { [param]: null };
        }

        return { [param]: value };
    };

    const selectTab = (value: Tab): void => {
        tab.value = value;

        if ('onSelect' in options) {
            options.onSelect(value);

            return;
        }

        router.replace({
            url: options.url(queryFor(value)),
            preserveScroll: true,
            preserveState: true,
        });
    };

    return { tab, selectTab };
};
