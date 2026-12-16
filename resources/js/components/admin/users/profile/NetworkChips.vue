<script setup lang="ts">
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { formatFullNumber } from '@/lib/utils';

const props = defineProps<{
    counts: Record<string, number>;
    testId: string;
}>();

const chips = computed(() =>
    Object.entries(props.counts).map(([network, count]) => ({
        network,
        count: formatFullNumber(count),
        label: getPlatformLabel(network),
    })),
);
</script>

<template>
    <ul class="flex flex-wrap gap-2" :data-testid="testId">
        <li
            v-for="chip in chips"
            :key="chip.network"
            class="inline-flex items-center gap-2 rounded-lg border border-border bg-card py-1.5 ps-1.5 pe-3"
            :data-testid="`${testId}-${chip.network}`"
        >
            <PlatformLogo :platform="chip.network" size="xs" />
            <span class="text-sm font-emphasis text-foreground tabular-nums">{{ chip.count }}</span>
            <span class="text-sm text-muted-foreground">{{ chip.label }}</span>
        </li>
    </ul>
</template>
