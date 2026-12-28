<script setup lang="ts">
import { computed } from 'vue';

import ProgressPie from '@/components/app/ProgressPie.vue';
import TransSlots from '@/components/app/TransSlots.vue';
import { Badge } from '@/components/ui/badge';
import type { BadgeVariant } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Progress } from '@/components/ui/progress';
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

type Tone = 'low' | 'medium' | 'high';

const LEVEL_TONES: Record<InboxScoreLevel, Tone> = {
    getting_started: 'low',
    finding_your_voice: 'medium',
    replying_regularly: 'medium',
    conversing_consistently: 'high',
    community_champion: 'high',
};

const TONE_STROKE_CLASSES: Record<Tone, string> = {
    low: 'stroke-destructive',
    medium: 'stroke-warning',
    high: 'stroke-success',
};

const TONE_BADGE_VARIANTS: Record<Tone, BadgeVariant> = {
    low: 'destructive-subtle',
    medium: 'warning',
    high: 'success',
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

type Translate = (key: string, replacements?: Record<string, string>) => string;
type TranslateChoice = (
    key: string,
    count: number,
    replacements?: Record<string, string>,
) => string;

const metricValue = (metric: Metric, translate: Translate): string =>
    translate('inbox.score.percent', { value: String(props.score[metric]) });

const basis = (translateChoice: TranslateChoice): string =>
    translateChoice('inbox.score.basis', props.score.comments_count, {
        answered: String(props.score.answered_count),
        count: String(props.score.comments_count),
        days: String(props.score.window_days),
    });

const tone = computed(() => LEVEL_TONES[props.score.level]);

const pieStrokeClass = computed(() => TONE_STROKE_CLASSES[tone.value]);

const levelBadgeVariant = computed(() => TONE_BADGE_VARIANTS[tone.value]);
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
                <TransSlots
                    :message="$t('inbox.score.badge')"
                    class="truncate"
                    data-testid="inbox-score-summary"
                >
                    <template #score>
                        <span class="font-emphasis text-foreground tabular-nums"
                            >{{ score.score }}/100</span
                        >
                    </template>
                </TransSlots>
            </button>
        </PopoverTrigger>

        <PopoverContent
            align="start"
            :side-offset="8"
            class="w-80 p-0"
            data-testid="inbox-score-popover"
        >
            <div>
                <div class="flex flex-col gap-2 px-4 py-3">
                    <p
                        class="truncate text-xs text-muted-foreground"
                        data-testid="inbox-score-title"
                    >
                        {{ $t(scopeKey, { channel: channelName }) }}
                    </p>
                    <div class="flex items-center justify-between gap-3">
                        <p class="flex items-baseline gap-1">
                            <span
                                class="font-heading text-3xl leading-8 font-medium text-foreground tabular-nums"
                                data-testid="inbox-score-value"
                                >{{ score.score }}</span
                            >
                            <span class="text-sm text-muted-foreground"
                                >/100</span
                            >
                        </p>
                        <Badge
                            :variant="levelBadgeVariant"
                            class="h-5 shrink-0 px-2"
                            data-testid="inbox-score-level"
                        >
                            {{ $t(`inbox.score.levels.${score.level}`) }}
                        </Badge>
                    </div>
                    <p
                        class="text-sm text-foreground"
                        data-testid="inbox-score-meaning"
                    >
                        {{ $t(`inbox.score.summary.${score.level}`) }}
                    </p>
                </div>

                <div
                    class="flex flex-col gap-4 border-t border-border px-4 py-3"
                >
                    <div
                        v-for="metric in METRICS"
                        :key="metric"
                        class="flex flex-col gap-1.5"
                        :data-testid="`inbox-score-metric-${metric}`"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="truncate text-sm font-emphasis text-foreground"
                                >{{ $t(`inbox.score.metrics.${metric}`) }}</span
                            >
                            <span
                                class="shrink-0 text-sm font-emphasis text-foreground tabular-nums"
                                >{{ metricValue(metric, $t) }}</span
                            >
                        </div>
                        <Progress
                            :model-value="score[metric]"
                            class="h-1.5"
                            :aria-label="$t(`inbox.score.metrics.${metric}`)"
                        />
                        <p
                            class="text-xs leading-4.5 text-muted-foreground"
                            :data-testid="`inbox-score-about-${metric}`"
                        >
                            {{ $t(`inbox.score.about.${metric}`) }}
                        </p>
                    </div>
                </div>

                <div
                    class="flex flex-col gap-0.5 border-t border-border px-4 py-3 text-xs leading-4.5 text-muted-foreground"
                >
                    <p data-testid="inbox-score-basis">
                        {{ basis($tChoice) }}
                    </p>
                    <p>{{ $t('inbox.score.not_counted') }}</p>
                </div>
            </div>
        </PopoverContent>
    </Popover>
</template>
