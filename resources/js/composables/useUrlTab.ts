import { router, usePage } from '@inertiajs/vue3';
import { type Ref, shallowRef } from 'vue';

import { filled } from '@/lib/helpers';

interface UrlTabOptions<Tab extends string> {
    tabs: readonly Tab[];
    initial?: Tab;
    param?: string;
    /** The page's URL for a query; the first tab sends the parameter as null, which leaves it out. */
    url?: (query: Record<string, string | null>) => string;
    onSelect?: (tab: Tab) => void;
}

export const useUrlTab = <Tab extends string>(
    options: UrlTabOptions<Tab>,
): { tab: Ref<Tab>; selectTab: (value: string | number) => void } => {
    const { tabs, initial, param = 'tab', url, onSelect } = options;
    const [fallback] = tabs;
    const page = usePage();

    const toTab = (value: string | null): Tab => {
        const known = tabs.find((tab) => tab === value);

        if (filled(known)) {
            return known;
        }

        return fallback;
    };

    const fromUrl = (): Tab => toTab(new URL(page.url, window.location.origin).searchParams.get(param));

    const initialTab = (): Tab => {
        if (filled(initial)) {
            return toTab(initial);
        }

        return fromUrl();
    };

    const tab: Ref<Tab> = shallowRef(initialTab());

    const queryFor = (value: Tab): Record<string, string | null> => {
        if (value === fallback) {
            return { [param]: null };
        }

        return { [param]: value };
    };

    /** Reka's `Tabs` emits `string | number`; ours are always text, so a number names no tab. */
    const selectTab = (value: string | number): void => {
        tab.value = toTab(String(value));

        if (filled(onSelect)) {
            onSelect(tab.value);

            return;
        }

        if (filled(url)) {
            router.replace({
                url: url(queryFor(tab.value)),
                preserveScroll: true,
                preserveState: true,
            });
        }
    };

    return { tab, selectTab };
};
