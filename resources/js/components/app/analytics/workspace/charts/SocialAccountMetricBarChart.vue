<script setup lang="ts">
import {
    VisAxis,
    VisAxisSelectors,
    VisStackedBar,
    VisStackedBarSelectors,
    VisXYContainer,
} from '@unovis/vue';
import { computed, h, onBeforeUnmount, ref, render, useTemplateRef, watch } from 'vue';

import {
    formatCountTick,
    socialAccountChartConfig,
} from '@/components/analytics/workspace/charts/socialAccountChart';
import AxisChannelRow from '@/components/app/analytics/workspace/charts/AxisChannelRow.vue';
import { Button } from '@/components/ui/button';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
    type ChartTooltipDetail,
    componentToString,
} from '@/components/ui/chart';
import { useChartAppContext } from '@/composables/analytics/useChartAppContext';
import { useBelowBreakpoint } from '@/composables/app/useBreakpoint';
import { accountColor } from '@/lib/analyticsColors';
import { filled } from '@/lib/helpers';
import { formatNumberCompact } from '@/lib/utils';
import type { AccountMetricRow } from '@/types/analytics';

const props = withDefaults(
    defineProps<{
        rows: AccountMetricRow[];
        colors: Record<string, string>;
        detail?: (index: number) => ChartTooltipDetail[];
        formatValue?: (value: number | null) => string;
    }>(),
    { detail: undefined, formatValue: formatNumberCompact },
);

const ROWS_PER_STEP = 20;
const ROW_HEIGHT = 37;
const X_AXIS_HEIGHT = 60;
const MIN_CHART_HEIGHT = 160;
const AVATAR_SIZE = 24;
const COLUMN_GAP = 12;
const COLUMN_WIDTH = { phone: 80, wide: 240 };
const PLOT_PADDING = { top: 12, right: 16 };

type RankedRow = { row: AccountMetricRow; index: number };
type BarPoint = { index: number; value: number; color: string; row: AccountMetricRow };
type TranslateChoice = (key: string, count: number, replacements: Record<string, string>) => string;

const appContext = useChartAppContext();
const belowSm = useBelowBreakpoint('sm');

const compareRanked = (left: RankedRow, right: RankedRow): number => {
    const leftValue = left.row.value;
    const rightValue = right.row.value;

    if (leftValue === rightValue) {
        return left.index - right.index;
    }

    if (filled(leftValue) && filled(rightValue)) {
        return rightValue - leftValue;
    }

    if (filled(leftValue)) {
        return -1;
    }

    return 1;
};

const ranked = computed((): RankedRow[] =>
    props.rows.map((row, index) => ({ row, index })).sort(compareRanked),
);

const shownCount = ref(ROWS_PER_STEP);
const shown = computed((): RankedRow[] => ranked.value.slice(0, shownCount.value));
const shownRows = computed((): AccountMetricRow[] => shown.value.map((item) => item.row));
const hiddenCount = computed((): number => props.rows.length - shown.value.length);
const hasHiddenRows = computed((): boolean => hiddenCount.value > 0);
const nextStep = computed((): number => Math.min(ROWS_PER_STEP, hiddenCount.value));
const rowSet = computed((): string => props.rows.map((row) => row.account.social_account_key).sort().join());

watch(rowSet, () => {
    shownCount.value = ROWS_PER_STEP;
});

const showMoreRows = (): void => {
    shownCount.value += ROWS_PER_STEP;
};

const showMoreLabel = (translateChoice: TranslateChoice): string =>
    translateChoice('analytics.dashboard.show_more_channels', nextStep.value, { count: String(nextStep.value) });

const barColor = (row: AccountMetricRow, index: number): string => {
    const color = props.colors[row.account.social_account_key];

    if (filled(color)) {
        return color;
    }

    return accountColor(index);
};

const chartData = computed((): BarPoint[] =>
    shownRows.value.map((row, index) => ({ index, value: row.value ?? 0, color: barColor(row, index), row })),
);
const chartConfig = computed(() =>
    socialAccountChartConfig(
        shownRows.value.map((row) => row.account),
        props.colors,
    ),
);
const chartStyle = computed(() => ({
    height: `${Math.max(MIN_CHART_HEIGHT, shownRows.value.length * ROW_HEIGHT + X_AXIS_HEIGHT)}px`,
}));
const columnWidth = computed((): number => {
    if (belowSm.value) {
        return COLUMN_WIDTH.phone;
    }

    return COLUMN_WIDTH.wide;
});
const chartPadding = computed(() => ({
    ...PLOT_PADDING,
    bottom: 0,
    left: columnWidth.value + COLUMN_GAP,
}));
const categoryTicks = computed(() => shownRows.value.map((_, index) => index));

const indexAccessor = (point: BarPoint): number => point.index;
const valueAccessor = (point: BarPoint): number => point.value;
const colorAccessor = (point: BarPoint): string => point.color;
const blankTick = (): string => '';

const detailFormatter = (key: string): ChartTooltipDetail[] => {
    const item = shown.value[Number(key.replace('account_', ''))];

    if (filled(item) && filled(props.detail)) {
        return props.detail(item.index);
    }

    return [];
};
const tooltipTemplate = computed(() =>
    componentToString(chartConfig.value, ChartTooltipContent, { detailFormatter }, appContext),
);
const tooltipTriggers = computed(() => ({
    [VisStackedBarSelectors.bar]: ({ datum }: { datum: BarPoint }): string | undefined =>
        tooltipTemplate.value?.({ [`account_${datum.index}`]: datum.row.value }),
}));

const barAttributes = {
    [VisStackedBarSelectors.bar]: { 'data-testid': 'analytics-account-bar' },
};
const tickAttributes = {
    [VisAxisSelectors.tick]: {
        'data-account-tick': (tick: number): string => String(Math.round(tick)),
    },
};

const avatarHosts: HTMLElement[] = [];
const avatarLayer = useTemplateRef<HTMLDivElement>('avatarLayer');

const unmountAvatars = (): void => {
    avatarHosts.splice(0).forEach((host) => {
        render(null, host);
        host.remove();
    });
};

onBeforeUnmount(unmountAvatars);

/**
 * The row's channel and number, as HTML laid over the chart at the tick's
 * position. Not a `<foreignObject>` inside the SVG: WebKit (every browser on
 * iOS) ignores the tick's transform there and draws every row at the chart's
 * corner.
 */
const placeAxisChannel = (
    layer: HTMLDivElement,
    svgOffset: { x: number; y: number },
    tick: SVGGElement,
    row: AccountMetricRow,
): void => {
    const origin = tick.getCTM();

    if (!origin) {
        return;
    }

    const host = document.createElement('div');

    host.className = 'absolute';
    host.dataset.testid = 'analytics-axis-channel';
    host.dataset.platform = row.account.platform;
    host.style.left = `${svgOffset.x}px`;
    host.style.top = `${svgOffset.y + origin.f - AVATAR_SIZE / 2}px`;
    host.style.width = `${columnWidth.value}px`;
    host.style.height = `${AVATAR_SIZE}px`;

    const content = h(AxisChannelRow, {
        account: row.account,
        value: props.formatValue(row.value),
    });
    content.appContext = appContext;
    render(content, host);
    avatarHosts.push(host);
    layer.appendChild(host);
};

const decorateTicks = (svg: SVGSVGElement): void => {
    unmountAvatars();

    const layer = avatarLayer.value;

    if (!layer) {
        return;
    }

    const svgBox = svg.getBoundingClientRect();
    const layerBox = layer.getBoundingClientRect();
    const svgOffset = {
        x: svgBox.left - layerBox.left,
        y: svgBox.top - layerBox.top,
    };

    svg.querySelectorAll<SVGGElement>('g[data-account-tick]').forEach((tick) => {
        const row = shownRows.value[Number(tick.getAttribute('data-account-tick'))];

        if (filled(row)) {
            placeAxisChannel(layer, svgOffset, tick, row);
        }
    });
};
</script>

<template>
    <div class="min-w-0">
        <ChartContainer
            :config="chartConfig"
            class="relative w-full"
            :style="chartStyle"
            data-testid="accounts-unovis-bar-chart"
        >
            <div
                ref="avatarLayer"
                class="pointer-events-none absolute inset-0 z-10"
            />
            <VisXYContainer
                :key="shownCount"
                :data="chartData"
                y-direction="south"
                :padding="chartPadding"
                :on-render-complete="decorateTicks"
            >
                <VisStackedBar
                    :x="indexAccessor"
                    :y="valueAccessor"
                    :color="colorAccessor"
                    orientation="horizontal"
                    :rounded-corners="4"
                    :bar-padding="0.4"
                    :bar-max-width="20"
                    :attributes="barAttributes"
                />
                <VisAxis
                    type="x"
                    :tick-format="formatCountTick"
                    :num-ticks="5"
                    :grid-line="true"
                    :domain-line="false"
                    :tick-line="false"
                />
                <VisAxis
                    type="y"
                    :tick-format="blankTick"
                    :tick-values="categoryTicks"
                    :duration="0"
                    :attributes="tickAttributes"
                    :grid-line="false"
                    :domain-line="false"
                    :tick-line="false"
                />
                <ChartTooltip :triggers="tooltipTriggers" />
            </VisXYContainer>
        </ChartContainer>
        <div v-if="hasHiddenRows" class="flex justify-center pt-3">
            <Button
                variant="outline"
                size="sm"
                data-testid="analytics-account-bars-show-more"
                @click="showMoreRows"
            >
                {{ showMoreLabel($tChoice) }}
            </Button>
        </div>
    </div>
</template>
