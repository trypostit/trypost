<script setup lang="ts">
import {
    VisAxis,
    VisStackedBar,
    VisStackedBarSelectors,
    VisXYContainer,
} from '@unovis/vue';
import { computed } from 'vue';

import { formatCountTick } from '@/components/analytics/workspace/charts/socialAccountChart';
import {
    type ChartConfig,
    ChartContainer,
    ChartTooltip,
    type ChartTooltipDetail,
    ChartTooltipContent,
    componentToString,
    numericTick,
} from '@/components/ui/chart';
import { DAILY_CHART_PADDING, useDayAxis } from '@/composables/admin/useDayAxis';
import { useChartAppContext } from '@/composables/analytics/useChartAppContext';
import { countOrZero } from '@/lib/admin/format';
import { filled, isNumber, transform } from '@/lib/helpers';
import { currencyFromCents, currencyFromMicros } from '@/lib/money';
import { formatFullNumber } from '@/lib/utils';
import type { AdminChartLabel, AdminChartSeries, MoneyUnit } from '@/types/admin/shared';

type ChartPoint = {
    index: number;
    [key: string]: number;
};

const props = defineProps<{
    days: string[];
    /** One per day; without them each day is labeled by its date. */
    labels?: AdminChartLabel[];
    series: AdminChartSeries[];
    testId?: string;
    /** The values are amounts of a US dollar in this unit: the axis and the tooltip total show them as money. */
    moneyUnit?: MoneyUnit;
    showTotal?: boolean;
}>();

const { ticks, formatDay, formatTooltipDay } = useDayAxis(() => props.days, () => props.labels);

const formatsAsMoney = computed((): boolean => filled(props.moneyUnit));

const formatMoney = (amount: number): string => {
    if (props.moneyUnit === 'micros') {
        return currencyFromMicros(amount);
    }

    return currencyFromCents(amount);
};

const formatValueTick = numericTick((tick, index, ticks): string => {
    if (formatsAsMoney.value) {
        return formatMoney(tick);
    }

    return formatCountTick(tick, index, ticks);
});

const includesTotal = computed((): boolean => {
    if (formatsAsMoney.value) {
        return true;
    }

    return props.showTotal;
});

const formatTotal = (total: number): string => {
    if (formatsAsMoney.value) {
        return formatMoney(total);
    }

    return formatFullNumber(total);
};

const formatDayTotal = numericTick((tick): ChartTooltipDetail | null => {
    if (!includesTotal.value) {
        return null;
    }

    const point = chartData.value[Math.round(tick)];

    if (filled(point)) {
        const total = props.series.reduce((sum, series) => sum + countOrZero(point, series.key), 0);

        return { label: 'Total', value: formatTotal(total) };
    }

    return null;
});

const chartConfig = computed(
    (): ChartConfig =>
        Object.fromEntries(
            props.series.map((series) => [
                series.key,
                { label: series.label, color: series.color },
            ]),
        ),
);

const chartData = computed<ChartPoint[]>(() =>
    props.days.map((_, index) => {
        const point: ChartPoint = { index };

        props.series.forEach((series) => {
            point[series.key] = countOrZero(series.values, index);
        });

        return point;
    }),
);

const xAccessor = (point: ChartPoint): number => point.index;
const yAccessors = computed(() =>
    props.series.map(
        (series) =>
            (point: ChartPoint): number =>
                countOrZero(point, series.key),
    ),
);
const barColors = computed(() => props.series.map((series) => series.color));

const seriesByKey = computed(() => new Map(props.series.map((series) => [series.key, series])));

const seriesDetails = (key: string, _value: number, x?: number | Date): ChartTooltipDetail[] => {
    const details = transform(seriesByKey.value.get(key), (series) => series.details);

    if (filled(details) && isNumber(x)) {
        return details(x);
    }

    return [];
};

const formatSeriesValue = (key: string, value: number, x?: number | Date): string => {
    const format = transform(seriesByKey.value.get(key), (series) => series.format);

    if (filled(format) && isNumber(x)) {
        return format(x, value);
    }

    return formatFullNumber(value);
};

const appContext = useChartAppContext();
const tooltipTemplate = computed(() =>
    componentToString(
        chartConfig.value,
        ChartTooltipContent,
        {
            labelFormatter: formatTooltipDay,
            totalFormatter: formatDayTotal,
            valueFormatter: formatSeriesValue,
            detailFormatter: seriesDetails,
        },
        appContext,
    ),
);
const tooltipTriggers = computed(() => ({
    [VisStackedBarSelectors.bar]: (bar: {
        datum: ChartPoint;
    }): string | undefined => tooltipTemplate.value?.(bar.datum, bar.datum.index),
}));
</script>

<template>
    <ChartContainer
        :config="chartConfig"
        cursor
        class="h-72 w-full sm:h-80 [--vis-stacked-bar-stroke-color:var(--card)] [--vis-stacked-bar-stroke-width:1.5px]"
        :data-testid="testId"
    >
        <VisXYContainer
            :data="chartData"
            :padding="DAILY_CHART_PADDING"
        >
            <VisStackedBar
                :x="xAccessor"
                :y="yAccessors"
                :color="barColors"
                :rounded-corners="4"
                :bar-padding="0.35"
                :bar-max-width="28"
            />
            <VisAxis
                type="x"
                :tick-format="formatDay"
                :tick-values="ticks"
                :grid-line="false"
                :domain-line="false"
                :tick-line="false"
            />
            <VisAxis
                type="y"
                :tick-format="formatValueTick"
                :num-ticks="5"
                :grid-line="true"
                :domain-line="false"
                :tick-line="false"
            />
            <ChartTooltip :triggers="tooltipTriggers" />
        </VisXYContainer>
    </ChartContainer>
</template>
