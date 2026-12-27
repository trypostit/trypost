<script setup lang="ts">
import { computed } from 'vue';

import InfoTip from '@/components/app/analytics/workspace/InfoTip.vue';
import { Badge } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Progress } from '@/components/ui/progress';
import date from '@/date';
import dayjs from '@/dayjs';
import { blank, filled } from '@/lib/helpers';
import type { InboxChannel, InboxScore } from '@/types/app/inbox';

const props = defineProps<{
    score: InboxScore;
    channels: InboxChannel[];
    channelIds: string[];
}>();

const METRICS = ['response_rate', 'response_speed', 'consistency'] as const;

type Metric = (typeof METRICS)[number];

const hasScore = computed(() => filled(props.score.score));

const scorePercent = computed(() => props.score.score ?? 0);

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

const summary = (translate: Translate): string => {
    if (hasScore.value) {
        return translate('inbox.score.badge', {
            score: String(props.score.score),
        });
    }

    return translate('inbox.score.badge_empty');
};

const metricValue = (metric: Metric, translate: Translate): string => {
    const value = props.score[metric];

    if (blank(value)) {
        return '—';
    }

    return translate('inbox.score.percent', { value: String(value) });
};

const metricPercent = (metric: Metric): number => props.score[metric] ?? 0;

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

const hasScoreShare = computed(() => scorePercent.value > 0);

const ringClass = computed((): string => {
    if (hasScore.value) {
        return 'stroke-primary-strong';
    }

    return 'stroke-border-strong';
});

const emptyTestId = computed((): string | undefined => {
    if (hasScore.value) {
        return undefined;
    }

    return 'inbox-score-empty';
});
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <button
                type="button"
                class="mt-0.5 flex max-w-full min-w-0 items-center gap-1 rounded-md text-sm text-muted-foreground transition-control hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-[state=open]:text-foreground"
                data-testid="inbox-score-badge"
            >
                <svg
                    viewBox="0 0 14 14"
                    class="size-3.5 shrink-0 -rotate-90"
                    aria-hidden="true"
                    data-testid="inbox-score-pie"
                    :data-percent="scorePercent"
                >
                    <circle
                        cx="7"
                        cy="7"
                        r="6.25"
                        fill="none"
                        stroke-width="1.5"
                        :class="ringClass"
                    />
                    <circle
                        v-if="hasScoreShare"
                        cx="7"
                        cy="7"
                        r="2.25"
                        fill="none"
                        stroke-width="4.5"
                        pathLength="100"
                        :stroke-dasharray="`${scorePercent} 100`"
                        class="stroke-primary-strong"
                    />
                </svg>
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
            <div :data-testid="emptyTestId">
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
                                    v-if="hasScore"
                                    class="font-heading text-2xl leading-8 font-medium text-foreground tabular-nums"
                                    data-testid="inbox-score-value"
                                    >{{ score.score }}</span
                                >
                                <span
                                    v-else
                                    class="font-heading text-2xl leading-8 font-medium text-muted-foreground"
                                    >—</span
                                >
                                <span class="text-sm text-muted-foreground"
                                    >/100</span
                                >
                            </p>
                        </div>
                        <Badge
                            v-if="score.level"
                            variant="secondary"
                            class="shrink-0"
                            data-testid="inbox-score-level"
                        >
                            {{ $t(`inbox.score.levels.${score.level}`) }}
                        </Badge>
                    </div>
                    <Progress :model-value="scorePercent" class="mt-3 h-1.5" />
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
                                class="flex min-w-0 items-center gap-0.5 text-sm text-muted-foreground"
                            >
                                <span class="truncate">{{
                                    $t(`inbox.score.metrics.${metric}`)
                                }}</span>
                                <InfoTip
                                    :text="$t(`inbox.score.about.${metric}`)"
                                    :test-id="`inbox-score-about-${metric}`"
                                />
                            </span>
                            <span
                                class="shrink-0 text-sm font-emphasis text-foreground tabular-nums"
                                >{{ metricValue(metric, $t) }}</span
                            >
                        </div>
                        <Progress
                            :model-value="metricPercent(metric)"
                            class="mt-1.5 h-1"
                            :aria-label="$t(`inbox.score.metrics.${metric}`)"
                        />
                    </div>
                </div>

                <p
                    class="border-t border-border px-4 py-3 text-xs text-muted-foreground"
                    data-testid="inbox-score-basis"
                >
                    <template v-if="hasScore">{{ basis($tChoice) }}</template>
                    <template v-else>{{ $t('inbox.score.empty') }}</template>
                </p>
            </div>
        </PopoverContent>
    </Popover>
</template>
