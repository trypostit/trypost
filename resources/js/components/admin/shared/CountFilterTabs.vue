<script setup lang="ts" generic="Value extends string">
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { filled } from '@/lib/helpers';
import type { CountFilterOption } from '@/types/admin/shared';

const props = defineProps<{
    options: CountFilterOption<Value>[];
    testIdPrefix: string;
}>();

const model = defineModel<Value>({ required: true });

/** Reka's `Tabs` gives back `string | number`; only one of these options is ever picked. */
const select = (value: string | number): void => {
    const picked = props.options.find((option) => option.value === value);

    if (filled(picked)) {
        model.value = picked.value;
    }
};
</script>

<template>
    <Tabs :model-value="model" @update:model-value="select">
        <TabsList>
            <TabsTrigger
                v-for="option in options"
                :key="option.value"
                :value="option.value"
                :data-testid="`${testIdPrefix}-${option.value}`"
            >
                {{ option.label }}
                <span class="text-xs text-muted-foreground tabular-nums">{{ option.count }}</span>
            </TabsTrigger>
        </TabsList>
    </Tabs>
</template>
