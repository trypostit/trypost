<script setup lang="ts">
import { IconAlertTriangle } from '@tabler/icons-vue';
import { computed } from 'vue';

import MultiSelectFilter from '@/components/MultiSelectFilter.vue';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { formatFullNumber } from '@/lib/utils';
import type { ErrorCategory, ErrorCategoryCount } from '@/types/admin/posts';

const props = defineProps<{
    categories: ErrorCategoryCount[];
}>();

const selectedCategories = defineModel<ErrorCategory[]>({ required: true });

/** A picked cause stays listed at 0 once a network filter empties it, so it can still be unticked. */
const options = computed(() => {
    const unlisted = selectedCategories.value
        .filter((category) => !props.categories.some((counted) => counted.category === category))
        .map((category) => ({ category, count: 0 }));

    return [...props.categories, ...unlisted].map(({ category, count }) => ({
        id: category,
        label: errorCategoryLabel(category),
        count: formatFullNumber(count),
    }));
});
</script>

<template>
    <MultiSelectFilter
        v-model="selectedCategories"
        :options="options"
        label="Causes"
        search-placeholder="Search causes"
        empty-message="No failures."
        select-all-label="Select all"
        deselect-all-label="Deselect all"
        test-id="admin-failed-category"
        icon-only-on-mobile
        sheet-below-sm
    >
        <template #icon>
            <IconAlertTriangle class="size-4" />
        </template>
        <template #option="{ option }">
            <span class="flex min-w-0 flex-1 items-center justify-between gap-3">
                <span class="min-w-0 truncate">{{ option.label }}</span>
                <span class="text-xs text-muted-foreground tabular-nums">{{ option.count }}</span>
            </span>
        </template>
    </MultiSelectFilter>
</template>
