<script setup lang="ts">
import { VisArea, VisAxis, VisLine, VisXYContainer } from '@unovis/vue';
import { computed, useId } from 'vue';

import { formatCountTick } from '@/components/analytics/workspace/charts/socialAccountChart';
import {
    type ChartConfig,
    ChartContainer,
    ChartCrosshair,
    ChartTooltip,
    ChartTooltipContent,
    componentToString,
} from '@/components/ui/chart';
import { DAILY_CHART_PADDING, useDayAxis } from '@/composables/admin/useDayAxis';
import { useChartAppContext } from '@/composables/analytics/useChartAppContext';
import { countOrZero } from '@/lib/admin/format';
import { blank } from '@/lib/helpers';

/** `day` keeps the tooltip's cache apart for two periods that have the same value at the same index. */
type ChartPoint = {
    index: number;
    day: string;
    value: number;
};

const props = defineProps<{
    days: string[];
    values: number[];
    label: string;
    color: string;
    testId?: string;
}>();

const { ticks, formatAxisLabel } = useDayAxis(() => props.days);

const chartConfig = computed(
    (): ChartConfig => ({ value: { label: props.label, color: props.color } }),
);

const chartData = computed<ChartPoint[]>(() =>
    props.days.map((day, index) => ({ index, day, value: countOrZero(props.values, index) })),
);

const yDomain = computed((): [number, number] => {
    if (blank(props.values)) {
        return [0, 1];
    }

    const lowest = Math.min(...props.values);
    const highest = Math.max(...props.values);
    const margin = Math.max(1, Math.round((highest - lowest) * 0.1));

    if (lowest < 0) {
        return [lowest - margin, highest + margin];
    }

    return [Math.max(0, lowest - margin), highest + margin];
});

const gradientId = `admin-line-fill-${useId()}`;
const svgDefs = computed(
    (): string => `<linearGradient id="${gradientId}" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0%" stop-color="${props.color}" stop-opacity="0.32" />
        <stop offset="100%" stop-color="${props.color}" stop-opacity="0" />
    </linearGradient>`,
);
const areaFill = `url(#${gradientId})`;

/** The fill stops at the bottom of the axis, not at zero: unovis stacks the area's height on its baseline. */
const areaBaseline = (): number => yDomain.value[0];
const areaHeight = (point: ChartPoint): number => point.value - yDomain.value[0];

const xAccessor = (point: ChartPoint): number => point.index;
const yAccessor = (point: ChartPoint): number => point.value;

const appContext = useChartAppContext();
const tooltipTemplate = computed(() =>
    componentToString(
        chartConfig.value,
        ChartTooltipContent,
        {
            labelFormatter: formatAxisLabel,
        },
        appContext,
    ),
);
</script>

<template>
    <ChartContainer :config="chartConfig" class="h-72 w-full sm:h-80" :data-testid="testId">
        <VisXYContainer
            :data="chartData"
            :y-domain="yDomain"
            :svg-defs="svgDefs"
            :padding="DAILY_CHART_PADDING"
        >
            <VisArea
                :x="xAccessor"
                :y="areaHeight"
                :baseline="areaBaseline"
                :color="areaFill"
                curve-type="monotoneX"
            />
            <VisLine
                :x="xAccessor"
                :y="yAccessor"
                :color="color"
                :line-width="2"
                curve-type="monotoneX"
            />
            <VisAxis
                type="x"
                :tick-format="formatAxisLabel"
                :tick-values="ticks"
                :grid-line="false"
                :domain-line="false"
                :tick-line="false"
            />
            <VisAxis
                type="y"
                :tick-format="formatCountTick"
                :num-ticks="5"
                :grid-line="true"
                :domain-line="false"
                :tick-line="false"
            />
            <ChartCrosshair
                :template="tooltipTemplate"
                color="var(--foreground)"
                :circle-radius="5"
                stroke-color="var(--card)"
                :stroke-width="2"
            />
            <ChartTooltip />
        </VisXYContainer>
    </ChartContainer>
</template>
