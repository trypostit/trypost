<script setup lang="ts" generic="Tab extends string">
import { router } from '@inertiajs/vue3';

import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { filled } from '@/lib/helpers';

const props = defineProps<{
    tabs: readonly Tab[];
    testIdPrefix: string;
    /**
     * The page's address when the open tab is the server's `tab` prop: picking a
     * tab visits it with `?tab=`, keeping the page, and the tab shows at once.
     */
    url?: string;
    /** Each tab is also a prop of the page, named like it and loaded when it opens. */
    loadsTabProps?: boolean;
}>();

const model = defineModel<Tab>({ required: true });

const reloadedProps = (tab: Tab): string[] => {
    if (props.loadsTabProps) {
        return ['tab', tab];
    }

    return ['tab'];
};

const visit = (url: string, tab: Tab): void => {
    router.get(
        url,
        { tab },
        {
            only: reloadedProps(tab),
            preserveState: true,
            preserveScroll: true,
            replace: true,
            optimistic: () => ({ tab }),
        },
    );
};

/** Reka's `Tabs` gives back `string | number`; only one of these tabs is ever picked. */
const select = (value: string | number): void => {
    const picked = props.tabs.find((tab) => tab === value);

    if (!filled(picked)) {
        return;
    }

    if (filled(props.url)) {
        visit(props.url, picked);

        return;
    }

    model.value = picked;
};
</script>

<template>
    <Tabs :model-value="model" @update:model-value="select">
        <TabsList variant="line">
            <TabsTrigger
                v-for="tab in tabs"
                :key="tab"
                :value="tab"
                :data-testid="`${testIdPrefix}-${tab}`"
            >
                <slot name="label" :tab="tab" />
            </TabsTrigger>
        </TabsList>
        <slot />
    </Tabs>
</template>
