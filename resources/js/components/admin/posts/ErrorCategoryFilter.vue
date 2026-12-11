<script setup lang="ts">
import { IconAlertTriangle } from '@tabler/icons-vue';
import { computed } from 'vue';

import MultiSelectFilter from '@/components/app/MultiSelectFilter.vue';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { filled } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { ErrorCategory } from '@/types/admin/posts';

const props = defineProps<{
    categories: { category: ErrorCategory; count: number }[];
}>();

const selectedCategories = defineModel<ErrorCategory[]>({ required: true });

/** A picked cause stays offered at 0 when a network filter empties it, so it can still be unticked. */
const countedCategories = computed((): { category: ErrorCategory; count: number }[] => {
    const missing = selectedCategories.value
        .filter((category) => !props.categories.some((counted) => counted.category === category))
        .map((category) => ({ category, count: 0 }));

    return [...props.categories, ...missing];
});

const options = computed(() =>
    countedCategories.value.map(({ category, count }) => ({
        id: category,
        label: errorCategoryLabel(category),
        count: formatFullNumber(count),
    })),
);

const countFor = (id: string): string => {
    const option = options.value.find((candidate) => candidate.id === id);

    if (filled(option)) {
        return option.count;
    }

    return '';
};

const isErrorCategory = (id: string): id is ErrorCategory =>
    countedCategories.value.some((counted) => counted.category === id);

const selectedIds = computed({
    get: (): string[] => selectedCategories.value,
    set: (ids: string[]): void => {
        selectedCategories.value = ids.filter(isErrorCategory);
    },
});
</script>

<template>
    <MultiSelectFilter
        v-model="selectedIds"
        :options="options"
        label="Causes"
        search-placeholder="Search causes"
        empty-message="No failures."
        select-all-label="Select all"
        deselect-all-label="Deselect all"
        test-id="admin-failed-category"
        content-class="w-72"
        icon-only-on-mobile
        sheet-below-sm
    >
        <template #icon>
            <IconAlertTriangle class="size-4" />
        </template>
        <template #option="{ option }">
            <span class="flex min-w-0 flex-1 items-center justify-between gap-3">
                <span class="min-w-0 truncate">{{ option.label }}</span>
                <span class="text-xs text-muted-foreground tabular-nums">{{ countFor(option.id) }}</span>
            </span>
        </template>
    </MultiSelectFilter>
</template>
