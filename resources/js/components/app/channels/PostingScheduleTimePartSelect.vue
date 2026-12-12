<script setup lang="ts">
import type { AcceptableValue } from 'reka-ui';
import { ref } from 'vue';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

withDefaults(
    defineProps<{
        value: string;
        label: string;
        options: string[];
        editLabel: string;
        testId: string;
        formatOption?: (option: string) => string;
    }>(),
    {
        formatOption: (option: string) => option,
    },
);

const emit = defineEmits<{
    change: [value: string];
}>();

const isOpen = ref(false);
const rendersOptions = ref(false);

const renderOptions = (): void => {
    rendersOptions.value = true;
};

const setOpen = (open: boolean): void => {
    if (open) {
        renderOptions();
    }

    isOpen.value = open;
};

const select = (value: AcceptableValue): void => {
    emit('change', String(value));
};
</script>

<template>
    <Select
        :model-value="value"
        :open="isOpen"
        @update:open="setOpen"
        @update:model-value="select"
    >
        <SelectTrigger
            size="sm"
            class="h-6 cursor-pointer gap-0 rounded-md border-0 bg-transparent px-2.5 text-sm font-medium text-muted-foreground tabular-nums shadow-none transition-control hover:bg-accent data-[state=open]:bg-accent data-[size=sm]:h-6 [&>svg]:hidden"
            :aria-label="editLabel"
            :data-testid="testId"
            @focus="renderOptions"
            @pointerenter="renderOptions"
        >
            <SelectValue>{{ label }}</SelectValue>
        </SelectTrigger>
        <SelectContent class="max-h-[359px]">
            <template v-if="rendersOptions">
                <SelectItem
                    v-for="option in options"
                    :key="option"
                    :value="option"
                >
                    {{ formatOption(option) }}
                </SelectItem>
            </template>
        </SelectContent>
    </Select>
</template>
