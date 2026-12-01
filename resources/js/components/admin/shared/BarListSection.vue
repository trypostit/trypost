<script setup lang="ts">
import { computed } from 'vue';

import BarList from '@/components/admin/shared/BarList.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { filled } from '@/lib/helpers';
import type { BarListRow } from '@/types/admin/shared';

const props = withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        rows: BarListRow[];
        testId: string;
        labelClass?: string;
        empty?: string;
    }>(),
    { labelClass: 'w-52', empty: 'Nothing in this period.' },
);

const hasRows = computed(() => filled(props.rows));
</script>

<template>
    <AnalyticsSection :title="title" :subtitle="subtitle" flush>
        <EmptyMessage v-if="!hasRows" variant="section">{{ empty }}</EmptyMessage>
        <BarList v-else :rows="rows" :label-class="labelClass" :test-id="testId">
            <template v-if="$slots.value" #value="{ row }">
                <slot name="value" :row="row" />
            </template>
        </BarList>
    </AnalyticsSection>
</template>
