<script setup lang="ts">
import { computed } from 'vue';

import InboxScoreDetails from '@/components/app/inbox/InboxScoreDetails.vue';
import ProgressPie from '@/components/app/ProgressPie.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { filled } from '@/lib/helpers';
import { channelName } from '@/types/app/channel';
import type {
    InboxChannel,
    InboxScore,
    InboxScored,
    InboxScoreLevel,
} from '@/types/app/inbox';

const props = defineProps<{
    score: InboxScore;
    channels: InboxChannel[];
    channelIds: string[];
}>();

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

const EMPTY_VALUE = '—';

const scored = computed((): InboxScored | null => {
    if (!filled(props.score.score)) {
        return null;
    }

    return props.score as InboxScored;
});

const displayedValue = computed((): string => {
    if (!scored.value) {
        return EMPTY_VALUE;
    }

    return String(scored.value.score);
});

const piePercent = computed((): number => {
    if (!scored.value) {
        return 0;
    }

    return scored.value.score;
});

const scoreLabel = (translate: Translate): string =>
    translate('inbox.score.badge', { score: `${displayedValue.value}/100` });

const windowLabel = (translate: Translate): string =>
    translate('inbox.score.window', { days: String(props.score.window_days) });

const emptyMessage = (translate: Translate): string =>
    translate('inbox.score.empty', { days: String(props.score.window_days) });

const pieStrokeClass = computed((): string => {
    if (!scored.value) {
        return TONE_STROKE_CLASSES.low;
    }

    return TONE_STROKE_CLASSES[LEVEL_TONES[scored.value.level]];
});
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
                    :percent="piePercent"
                    :stroke-class="pieStrokeClass"
                    test-id="inbox-score-pie"
                />
                <span class="tabular-nums" data-testid="inbox-score-summary"
                    ><span class="font-emphasis text-foreground">{{
                        displayedValue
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
            <div class="flex flex-col px-4 pt-3 pb-2">
                <div class="flex items-center justify-between gap-3">
                    <p class="flex min-w-0 items-baseline gap-1.5 text-sm">
                        <span
                            class="truncate text-foreground"
                            data-testid="inbox-score-title"
                            >{{ scopeTitle($t) }}</span
                        >
                        <span
                            class="shrink-0 text-xs text-muted-foreground"
                            data-testid="inbox-score-window"
                            >{{ windowLabel($t) }}</span
                        >
                    </p>
                    <span
                        class="shrink-0 font-heading text-2xl leading-8 font-semibold text-foreground tabular-nums"
                        data-testid="inbox-score-value"
                        >{{ displayedValue }}</span
                    >
                </div>
            </div>
            <InboxScoreDetails v-if="scored" :score="scored" />
            <p
                v-else
                class="border-t border-border px-4 py-3 text-sm text-muted-foreground"
                data-testid="inbox-score-empty"
            >
                {{ emptyMessage($t) }}
            </p>
        </PopoverContent>
    </Popover>
</template>
