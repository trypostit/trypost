import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { numericTick } from '@/components/ui/chart';
import date from '@/date';
import { filled } from '@/lib/helpers';
import type { AdminChartLabel } from '@/types/admin/shared';

const MAX_TICKS = 8;

export const DAILY_CHART_PADDING = { top: 14, right: 8, bottom: 8, left: 0 };

const dayLabel = (day: string): AdminChartLabel => {
    const label = date.formatMonthDay(day);

    return { axis: label, tooltip: label };
};

export const useDayAxis = (
    days: MaybeRefOrGetter<string[]>,
    periodLabels?: MaybeRefOrGetter<AdminChartLabel[] | undefined>,
): {
    ticks: ComputedRef<number[]>;
    formatAxisLabel: ReturnType<typeof numericTick<string>>;
    formatTooltipLabel: ReturnType<typeof numericTick<string>>;
} => {
    const labels = computed((): AdminChartLabel[] => {
        const given = toValue(periodLabels);

        if (filled(given)) {
            return given;
        }

        return toValue(days).map(dayLabel);
    });

    const ticks = computed((): number[] => {
        const step = Math.max(1, Math.ceil(toValue(days).length / MAX_TICKS));

        return toValue(days)
            .map((_, index) => index)
            .filter((index) => index % step === 0);
    });

    const labelAt = (tick: number, key: keyof AdminChartLabel): string => {
        const label = labels.value[Math.round(tick)];

        if (filled(label)) {
            return label[key];
        }

        return '';
    };

    const formatAxisLabel = numericTick((tick): string => labelAt(tick, 'axis'));

    const formatTooltipLabel = numericTick((tick): string => labelAt(tick, 'tooltip'));

    return { ticks, formatAxisLabel, formatTooltipLabel };
};
