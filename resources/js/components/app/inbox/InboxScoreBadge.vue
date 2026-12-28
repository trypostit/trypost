<script setup lang="ts">
import { IconBulb, IconCaretUpFilled } from '@tabler/icons-vue';
import { computed } from 'vue';

import ProgressPie from '@/components/app/ProgressPie.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { clamp } from '@/lib/helpers';
import { channelName } from '@/types/app/channel';
import type {
    InboxChannel,
    InboxScored,
    InboxScoreLevel,
} from '@/types/app/inbox';

const props = defineProps<{
    score: InboxScored;
    channels: InboxChannel[];
    channelIds: string[];
}>();

const METRICS = ['response_rate', 'response_speed', 'consistency'] as const;

type Tone = 'low' | 'medium' | 'high';

const LEVEL_TONES: Record<InboxScoreLevel, Tone> = {
    getting_started: 'low',
    finding_your_voice: 'medium',
    replying_regularly: 'medium',
    conversing_consistently: 'high',
    community_champion: 'high',
};

const TONE_STROKE_CLASSES: Record<Tone, string> = {
    low: 'stroke-primary',
    medium: 'stroke-primary',
    high: 'stroke-success',
};

type Metric = (typeof METRICS)[number];

type Quality = 'great' | 'good' | 'low';

const GREAT_FROM = 80;

const GOOD_FROM = 50;

const QUALITY_DOT_CLASSES: Record<Quality, string> = {
    great: 'bg-green-500',
    good: 'bg-yellow-400',
    low: 'bg-red-500',
};

const selectedChannel = computed((): InboxChannel | null => {
    if (props.channelIds.length !== 1) {
        return null;
    }

    return (
        props.channels.find((channel) => channel.id === props.channelIds[0]) ??
        null
    );
});

const scopeTitle = (translate: Translate): string => {
    if (selectedChannel.value) {
        return channelName(selectedChannel.value);
    }

    if (props.channelIds.length > 1) {
        return translate('inbox.score.title_selected');
    }

    return translate('inbox.score.title_all');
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

const scoreLabel = (translate: Translate): string =>
    translate('inbox.score.badge', { score: `${props.score.score}/100` });

const basis = (translateChoice: TranslateChoice): string =>
    translateChoice('inbox.score.basis', props.score.comments_count, {
        answered: String(props.score.answered_count),
        count: String(props.score.comments_count),
        days: String(props.score.window_days),
    });

const SCALE_ZONES = [
    { key: 'low', width: '50%', class: 'bg-red-500' },
    { key: 'good', width: '30%', class: 'bg-yellow-400' },
    { key: 'great', width: '20%', class: 'bg-green-500' },
] as const;

const MARKER_EDGE = 2;

const markerPosition = computed(
    (): string =>
        `${clamp(props.score.score, MARKER_EDGE, 100 - MARKER_EDGE)}%`,
);

const tone = computed(() => LEVEL_TONES[props.score.level]);

const pieStrokeClass = computed(() => TONE_STROKE_CLASSES[tone.value]);
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <button
                type="button"
                class="inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full border border-border bg-background px-2.5 text-sm transition-control hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-[state=open]:bg-accent"
                :aria-label="scoreLabel($t)"
                data-testid="inbox-score-badge"
            >
                <ProgressPie
                    :percent="score.score"
                    :stroke-class="pieStrokeClass"
                    test-id="inbox-score-pie"
                />
                <span class="tabular-nums" data-testid="inbox-score-summary"
                    ><span class="font-emphasis text-foreground">{{
                        score.score
                    }}</span
                    ><span class="text-muted-foreground">/100</span></span
                >
            </button>
        </PopoverTrigger>

        <PopoverContent
            align="start"
            :side-offset="8"
            class="w-88 p-0"
            data-testid="inbox-score-popover"
        >
            <div class="flex flex-col gap-3 px-4 pt-3 pb-4">
                <p
                    class="truncate text-xs text-muted-foreground"
                    data-testid="inbox-score-title"
                >
                    {{ scopeTitle($t) }}
                </p>
                <div class="flex items-baseline justify-between gap-3">
                    <p class="flex items-baseline gap-1">
                        <span
                            class="font-heading text-3xl leading-8 font-medium text-foreground tabular-nums"
                            data-testid="inbox-score-value"
                            >{{ score.score }}</span
                        >
                        <span class="text-sm text-muted-foreground">/100</span>
                    </p>
                </div>
                <div data-testid="inbox-score-scale">
                    <div class="flex h-2 overflow-hidden rounded-full">
                        <div
                            v-for="zone in SCALE_ZONES"
                            :key="zone.key"
                            class="h-full"
                            :class="zone.class"
                            :style="{ width: zone.width }"
                        />
                    </div>
                    <div class="relative h-4">
                        <IconCaretUpFilled
                            class="absolute top-0.5 size-3.5 -translate-x-1/2 text-foreground"
                            :style="{ left: markerPosition }"
                            data-testid="inbox-score-marker"
                            :data-score="score.score"
                        />
                    </div>
                    <div
                        class="flex justify-between text-xs text-muted-foreground tabular-nums"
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

            <div
                class="flex items-start gap-2 border-t border-border px-4 py-3"
            >
                <IconBulb
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                />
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
        </PopoverContent>
    </Popover>
</template>
