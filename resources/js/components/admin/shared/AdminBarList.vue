<script setup lang="ts">
import { computed } from 'vue';

import AdminBarRows from '@/components/admin/shared/AdminBarRows.vue';
import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { filled } from '@/lib/helpers';
import type { AdminBarRow } from '@/types/admin/shared';

const props = withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        rows: AdminBarRow[];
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
        <AdminEmptyState v-if="!hasRows" variant="section">{{ empty }}</AdminEmptyState>
        <AdminBarRows v-else :rows="rows" :label-class="labelClass" :test-id="testId">
            <template v-if="$slots['value']" #value="{ row }">
                <slot name="value" :row="row" />
            </template>
        </AdminBarRows>
    </AnalyticsSection>
</template>
