import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { numericTick } from '@/components/ui/chart';
import date from '@/date';
import { filled } from '@/lib/helpers';

export const DAILY_CHART_PADDING = { top: 14, right: 8, bottom: 8, left: 0 };

export const useDailyChart = (
    days: MaybeRefOrGetter<string[]>,
    tooltipLabels?: MaybeRefOrGetter<string[] | undefined>,
): {
    buckets: ComputedRef<{ start: string }[]>;
    formatTooltipLabel: ReturnType<typeof numericTick<string>>;
} => {
    const labels = computed((): string[] => {
        const given = toValue(tooltipLabels);

        if (filled(given)) {
            return given;
        }

        return toValue(days).map((day) => date.formatMonthDay(day));
    });

    const buckets = computed(() => toValue(days).map((day) => ({ start: day })));

    const formatTooltipLabel = numericTick((tick): string => labels.value[Math.round(tick)] ?? '');

    return { buckets, formatTooltipLabel };
};
