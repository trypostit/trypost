<script setup lang="ts">
import { IconBulb } from '@tabler/icons-vue';
import { computed } from 'vue';

import { clamp } from '@/lib/helpers';
import type { InboxScored } from '@/types/app/inbox';

const props = defineProps<{
    score: InboxScored;
}>();

const METRICS = ['response_rate', 'response_speed', 'consistency'] as const;

type Metric = (typeof METRICS)[number];

type Quality = 'great' | 'good' | 'low';

const GREAT_FROM = 80;

const GOOD_FROM = 50;

const QUALITY_DOT_CLASSES: Record<Quality, string> = {
    great: 'bg-green-600',
    good: 'bg-yellow-400',
    low: 'bg-red-500',
};

type Translate = (key: string, replacements?: Record<string, string>) => string;

type TranslateChoice = (
    key: string,
    count: number,
    replacements?: Record<string, string>,
) => string;

const metricValue = (metric: Metric, translate: Translate): string =>
    translate('inbox.score.percent', { value: String(props.score[metric]) });

const qualityOf = (metric: Metric): Quality => {
    if (props.score[metric] >= GREAT_FROM) {
        return 'great';
    }

    if (props.score[metric] >= GOOD_FROM) {
        return 'good';
    }

    return 'low';
};

const qualityDotClass = (metric: Metric): string =>
    QUALITY_DOT_CLASSES[qualityOf(metric)];

const qualityLabel = (metric: Metric, translate: Translate): string =>
    translate(`inbox.score.quality.${qualityOf(metric)}`);

const weakestMetric = computed((): Metric => {
    let weakest: Metric = METRICS[0];

    for (const metric of METRICS) {
        if (props.score[metric] < props.score[weakest]) {
            weakest = metric;
        }
    }

    return weakest;
});

const tipKey = computed((): string => {
    if (props.score[weakestMetric.value] >= GREAT_FROM) {
        return 'inbox.score.tips.keep_going';
    }

    return `inbox.score.tips.${weakestMetric.value}`;
});

const basis = (translateChoice: TranslateChoice): string =>
    translateChoice('inbox.score.basis', props.score.comments_count, {
        answered: String(props.score.answered_count),
        count: String(props.score.comments_count),
        days: String(props.score.window_days),
    });

const MARKER_EDGE = 1;

const markerPosition = computed(
    (): string =>
        `${clamp(props.score.score, MARKER_EDGE, 100 - MARKER_EDGE)}%`,
);
</script>

<template>
    <div class="flex flex-col">
        <div class="px-4 pb-4">
            <div class="mt-2" data-testid="inbox-score-scale">
                <div
                    class="relative h-2 rounded-full bg-[linear-gradient(to_right,#ef4444,#f97316,#facc15,#84cc16,#16a34a)]"
                >
                    <span
                        class="absolute top-1/2 h-4 w-1 -translate-x-1/2 -translate-y-1/2 rounded-full bg-foreground ring-2 ring-popover"
                        :style="{ left: markerPosition }"
                        data-testid="inbox-score-marker"
                        :data-score="score.score"
                    />
                </div>
                <div
                    class="mt-1.5 flex justify-between text-xs text-muted-foreground tabular-nums"
                >
                    <span>0</span>
                    <span>100</span>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-2.5 border-t border-border px-4 py-3">
            <div
                v-for="metric in METRICS"
                :key="metric"
                class="flex items-center justify-between gap-3"
                :data-testid="`inbox-score-metric-${metric}`"
            >
                <span class="truncate text-sm text-foreground">{{
                    $t(`inbox.score.metrics.${metric}`)
                }}</span>
                <span class="flex shrink-0 items-center gap-1.5 text-sm">
                    <span
                        class="size-1.5 rounded-full"
                        :class="qualityDotClass(metric)"
                    />
                    <span
                        class="font-emphasis text-foreground"
                        :data-testid="`inbox-score-quality-${metric}`"
                        >{{ qualityLabel(metric, $t) }}</span
                    >
                    <span
                        class="w-10 text-right text-muted-foreground tabular-nums"
                        >{{ metricValue(metric, $t) }}</span
                    >
                </span>
            </div>
        </div>

        <div class="flex items-start gap-2 border-t border-border px-4 py-3">
            <IconBulb class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div class="flex min-w-0 flex-col gap-1">
                <p
                    class="text-sm text-foreground"
                    data-testid="inbox-score-tip"
                >
                    {{ $t(tipKey) }}
                </p>
                <p
                    class="text-xs text-muted-foreground"
                    data-testid="inbox-score-basis"
                >
                    {{ basis($tChoice) }}
                </p>
            </div>
        </div>
    </div>
</template>
