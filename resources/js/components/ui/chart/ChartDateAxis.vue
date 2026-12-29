<script setup lang="ts">
import { ChartXAxis, useDateAxisLabels } from '@/components/ui/chart';

/** `ChartXAxis` for buckets of time: it writes each one's date. */
const props = defineProps<{
    buckets: { start: string }[];
}>();

const labels = useDateAxisLabels(() => props.buckets);
</script>

<template>
    <ChartXAxis :labels="labels" />
</template>
