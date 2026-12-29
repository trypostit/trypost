<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    reactions: string[];
    outbound: boolean;
}>();

interface ReactionCount {
    emoji: string;
    count: number;
}

const reactionCounts = computed((): ReactionCount[] => {
    const counts = new Map<string, number>();

    for (const emoji of props.reactions) {
        counts.set(emoji, (counts.get(emoji) ?? 0) + 1);
    }

    return Array.from(counts, ([emoji, count]) => ({ emoji, count }));
});

const reactionsClass = computed((): string => {
    if (props.outbound) {
        return 'me-2';
    }

    return 'ms-2';
});

const showsReactionCount = (reaction: ReactionCount): boolean =>
    reaction.count > 1;
</script>

<template>
    <span
        class="-mt-2 flex items-center gap-1 rounded-full border border-border bg-card px-1.5 text-sm leading-6"
        :class="reactionsClass"
        data-testid="inbox-direct-message-reactions"
    >
        <span
            v-for="reaction in reactionCounts"
            :key="reaction.emoji"
            class="flex items-center gap-0.5"
        >
            {{ reaction.emoji }}
            <span
                v-if="showsReactionCount(reaction)"
                class="text-xs text-muted-foreground tabular-nums"
                >{{ reaction.count }}</span
            >
        </span>
    </span>
</template>
