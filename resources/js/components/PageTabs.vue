<script setup lang="ts" generic="Tab extends string">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { filled } from '@/lib/helpers';

const props = defineProps<{
    /** The open tab as the page has it: a tab, or anything else (an unknown `?tab=`), which opens the first. */
    modelValue: string | null;
    tabs: readonly Tab[];
    testIdPrefix: string;
    keepsTabInUrl?: boolean;
    /** Each tab is also a prop of the page, named like it and loaded when it opens. */
    loadsTabProps?: boolean;
}>();

const emit = defineEmits<{
    'update:modelValue': [tab: Tab];
}>();

const openTab = computed((): Tab => {
    const open = props.tabs.find((tab) => tab === props.modelValue);

    if (filled(open)) {
        return open;
    }

    return props.tabs[0];
});

const reloadedProps = (tab: Tab): string[] => {
    if (props.loadsTabProps) {
        return ['tab', tab];
    }

    return ['tab'];
};

const page = usePage();

/** A plain visit, not `router.reload()`: a reload always runs async, so a slow tab answering after a faster one would win. Reset, so a paged tab opened again starts from its first page instead of adding it to the pages it had. */
const visit = (tab: Tab): void => {
    router.get(page.url, { tab }, {
        only: reloadedProps(tab),
        reset: reloadedProps(tab),
        preserveState: true,
        preserveScroll: true,
        replace: true,
        optimistic: () => ({ tab }),
    });
};

/** Reka's `Tabs` gives back `string | number`; only one of these tabs is ever picked. */
const select = (value: string | number): void => {
    const picked = props.tabs.find((tab) => tab === value);

    if (!filled(picked)) {
        return;
    }

    if (props.keepsTabInUrl) {
        visit(picked);

        return;
    }

    emit('update:modelValue', picked);
};
</script>

<template>
    <Tabs :model-value="openTab" @update:model-value="select">
        <div
            class="flex min-w-0 items-center gap-2 shadow-[inset_0_-1px_0_var(--color-border-strong)]"
        >
            <TabsList variant="line" class="min-w-0 flex-1 shadow-none">
                <TabsTrigger
                    v-for="tab in tabs"
                    :key="tab"
                    :value="tab"
                    :data-testid="`${testIdPrefix}-${tab}`"
                >
                    <slot name="label" :tab="tab" />
                </TabsTrigger>
            </TabsList>
            <div
                v-if="$slots.actions"
                class="flex shrink-0 items-center gap-2"
                :data-testid="`${testIdPrefix}-actions`"
            >
                <slot name="actions" :tab="openTab" />
            </div>
        </div>
        <slot :tab="openTab" />
    </Tabs>
</template>
