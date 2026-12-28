<script setup lang="ts">
import { computed } from 'vue';

import ProgressPie from '@/components/app/ProgressPie.vue';
import { Badge } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Progress } from '@/components/ui/progress';
import date from '@/date';
import dayjs from '@/dayjs';
import { filled } from '@/lib/helpers';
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

const LEVEL_STROKE_CLASSES: Record<InboxScoreLevel, string> = {
    getting_started: 'stroke-destructive',
    finding_your_voice: 'stroke-warning',
    replying_regularly: 'stroke-warning',
    conversing_consistently: 'stroke-success',
    community_champion: 'stroke-success',
};

type Metric = (typeof METRICS)[number];

const selectedChannel = computed((): InboxChannel | null => {
    if (props.channelIds.length !== 1) {
        return null;
    }

    return (
        props.channels.find((channel) => channel.id === props.channelIds[0]) ??
        null
    );
});

const scopeKey = computed((): string => {
    if (selectedChannel.value) {
        return 'inbox.score.title_channel';
    }

    if (props.channelIds.length > 1) {
        return 'inbox.score.title_selected';
    }

    return 'inbox.score.title_all';
});

const channelName = computed((): string => {
    if (!selectedChannel.value) {
        return '';
    }

    if (filled(selectedChannel.value.display_name)) {
        return selectedChannel.value.display_name;
    }

    return selectedChannel.value.username;
});

const localDay = (instant: string): string =>
    dayjs(instant).tz(props.score.timezone).format('YYYY-MM-DD');

const period = computed(() =>
    date.formatDayMonthYearRange({
        start: localDay(props.score.starts_at),
        end: localDay(props.score.ends_at),
    }),
);

type Translate = (key: string, replacements?: Record<string, string>) => string;
type TranslateChoice = (
    key: string,
    count: number,
    replacements?: Record<string, string>,
) => string;

const summary = (translate: Translate): string =>
    translate('inbox.score.badge', { score: String(props.score.score) });

const metricValue = (metric: Metric, translate: Translate): string =>
    translate('inbox.score.percent', { value: String(props.score[metric]) });

const basis = (translateChoice: TranslateChoice): string => {
    const answered = translateChoice(
        'inbox.score.basis',
        props.score.comments_count,
        {
            answered: String(props.score.answered_count),
            count: String(props.score.comments_count),
        },
    );

    return `${answered} · ${period.value}`;
};

const pieStrokeClass = computed(() => LEVEL_STROKE_CLASSES[props.score.level]);
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <button
                type="button"
                class="flex max-w-full min-w-0 items-center gap-1 rounded-md text-sm text-muted-foreground transition-control hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-[state=open]:text-foreground"
                data-testid="inbox-score-badge"
            >
                <ProgressPie
                    :percent="score.score"
                    :stroke-class="pieStrokeClass"
                    test-id="inbox-score-pie"
                />
                <span class="truncate" data-testid="inbox-score-summary">{{
                    summary($t)
                }}</span>
            </button>
        </PopoverTrigger>

        <PopoverContent
            align="start"
            :side-offset="8"
            class="w-80 p-0"
            data-testid="inbox-score-popover"
        >
            <div>
                <div class="px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p
                                class="text-xs text-muted-foreground"
                                data-testid="inbox-score-title"
                            >
                                {{ $t(scopeKey, { channel: channelName }) }}
                            </p>
                            <p class="flex items-baseline gap-1">
                                <span
                                    class="font-heading text-2xl leading-8 font-medium text-foreground tabular-nums"
                                    data-testid="inbox-score-value"
                                    >{{ score.score }}</span
                                >
                                <span class="text-sm text-muted-foreground"
                                    >/100</span
                                >
                            </p>
                        </div>
                        <Badge
                            variant="secondary"
                            class="shrink-0"
                            data-testid="inbox-score-level"
                        >
                            {{ $t(`inbox.score.levels.${score.level}`) }}
                        </Badge>
                    </div>
                    <Progress :model-value="score.score" class="mt-3 h-1.5" />
                </div>

                <div
                    class="flex flex-col gap-3 border-t border-border px-4 py-3"
                >
                    <div
                        v-for="metric in METRICS"
                        :key="metric"
                        :data-testid="`inbox-score-metric-${metric}`"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="truncate text-sm text-muted-foreground"
                                >{{ $t(`inbox.score.metrics.${metric}`) }}</span
                            >
                            <span
                                class="shrink-0 text-sm font-emphasis text-foreground tabular-nums"
                                >{{ metricValue(metric, $t) }}</span
                            >
                        </div>
                        <Progress
                            :model-value="score[metric]"
                            class="mt-1.5 h-1"
                            :aria-label="$t(`inbox.score.metrics.${metric}`)"
                        />
                        <p
                            class="mt-1.5 text-xs leading-4.5 text-muted-foreground"
                            :data-testid="`inbox-score-about-${metric}`"
                        >
                            {{ $t(`inbox.score.about.${metric}`) }}
                        </p>
                    </div>
                </div>

                <p
                    class="border-t border-border px-4 py-3 text-xs text-muted-foreground"
                    data-testid="inbox-score-basis"
                >
                    {{ basis($tChoice) }}
                </p>
            </div>
        </PopoverContent>
    </Popover>
</template>
