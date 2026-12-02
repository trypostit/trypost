<script setup lang="ts">
import { computed } from 'vue';

import BreakdownArtIcon from '@/components/admin/billing/insights/BreakdownArtIcon.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { welcomeOptionArt } from '@/lib/welcomeOptions';
import type { AdminBreakdownRow, BreakdownArt } from '@/types/admin/billing';

const props = withDefaults(
    defineProps<{
        title: string;
        subtitle: string;
        rows: AdminBreakdownRow[];
        art: Record<string, BreakdownArt>;
        testId: string;
        showsSubscribed?: boolean;
    }>(),
    { showsSubscribed: true },
);

const hasRows = computed(() => filled(props.rows));

const largestCount = computed((): number => Math.max(1, ...props.rows.map((row) => row.count)));

const barStyle = (row: AdminBreakdownRow): { width: string } => ({ width: `${(row.count / largestCount.value) * 100}%` });

const artFor = (row: AdminBreakdownRow): BreakdownArt => welcomeOptionArt(props.art, row.value);
</script>

<template>
    <AnalyticsSection :title="title" :subtitle="subtitle" flush>
        <EmptyMessage v-if="!hasRows" variant="section">No answers in this period.</EmptyMessage>
        <template v-else>
            <div
                class="flex items-center gap-3 border-t border-border px-4 pt-3 pb-1 text-xs text-muted-foreground sm:px-5"
            >
                <span class="flex-1">Answer</span>
                <span class="w-12 text-right">People</span>
                <span class="w-14 text-right">Share</span>
                <span v-if="showsSubscribed" class="w-16 text-right">Subscribed</span>
            </div>
            <ul class="flex flex-col pb-2" :data-testid="testId">
                <li
                    v-for="row in rows"
                    :key="row.value"
                    class="flex items-center gap-3 px-4 py-1.5 sm:px-5"
                >
                    <BreakdownArtIcon :art="artFor(row)" />
                    <span class="flex min-w-0 flex-1 flex-col gap-1">
                        <span class="truncate text-sm text-foreground">{{ row.label }}</span>
                        <span class="h-1.5 overflow-hidden rounded-full bg-muted">
                            <span
                                class="block h-full rounded-full bg-primary-text"
                                :style="barStyle(row)"
                            />
                        </span>
                    </span>
                    <span class="w-12 text-right text-sm font-medium text-foreground tabular-nums">{{
                        formatFullNumber(row.count)
                    }}</span>
                    <span class="w-14 text-right text-sm text-muted-foreground tabular-nums">{{
                        formatPercent(row.share, 1)
                    }}</span>
                    <span
                        v-if="showsSubscribed"
                        class="w-16 text-right text-sm text-muted-foreground tabular-nums"
                        >{{ formatPercent(row.subscribed_rate, 1) }}</span
                    >
                </li>
            </ul>
        </template>
    </AnalyticsSection>
</template>
