<script setup lang="ts" generic="Tab extends string">
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { filled } from '@/lib/helpers';

const props = defineProps<{
    tabs: readonly Tab[];
    testIdPrefix: string;
}>();

const model = defineModel<Tab>({ required: true });

/** Reka's `Tabs` gives back `string | number`; only one of these tabs is ever picked. */
const select = (value: string | number): void => {
    const picked = props.tabs.find((tab) => tab === value);

    if (filled(picked)) {
        model.value = picked;
    }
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
