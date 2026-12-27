<script setup lang="ts">
import {
    IconChevronDown,
    IconChevronUp,
    IconLayoutSidebarLeftExpand,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import {
    answeredCount,
    answeredPercentage as shareOfAnswered,
} from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import type { InboxPostConversation } from '@/types/app/inbox';

const props = defineProps<{
    conversation: InboxPostConversation;
    hasPrevious: boolean;
    hasNext: boolean;
}>();

const emit = defineEmits<{
    'show-posts': [];
    previous: [];
    next: [];
}>();

const total = computed(() => props.conversation.inbound_count);

/** The same number the status line says it answered, so the two never disagree. */
const shownAnsweredCount = computed((): number => {
    if (!filled(props.conversation.answered_count)) {
        return answeredCount(props.conversation);
    }

    return Math.min(props.conversation.answered_count, total.value);
});

const answeredPercentage = computed(() =>
    shareOfAnswered(shownAnsweredCount.value, total.value),
);

const hasOpen = computed(() => props.conversation.open_count > 0);

const showPosts = (): void => {
    emit('show-posts');
};

const goToPrevious = (): void => {
    emit('previous');
};

const goToNext = (): void => {
    emit('next');
};
</script>

<template>
    <div
        class="flex h-8 min-w-0 items-center gap-3"
        data-testid="inbox-post-navigator"
    >
        <InboxTooltip :label="$t('inbox.posts.show')">
            <Button
                variant="outline"
                size="icon"
                class="shrink-0 border-border text-muted-foreground"
                :aria-label="$t('inbox.posts.show')"
                aria-expanded="false"
                data-testid="inbox-posts-show"
                @click="showPosts"
            >
                <IconLayoutSidebarLeftExpand class="size-4 rtl:-scale-x-100" />
            </Button>
        </InboxTooltip>

        <div
            class="flex h-5 min-w-0 flex-1 items-center gap-2"
            :aria-description="
                $t('inbox.posts.progress', {
                    percent: String(answeredPercentage),
                    count: String(conversation.open_count),
                })
            "
        >
            <Progress
                :model-value="answeredPercentage"
                class="h-0.5 min-w-0 flex-1"
                aria-hidden="true"
            />
            <span
                class="shrink-0 text-sm text-foreground tabular-nums"
                data-testid="inbox-post-navigator-count"
                >{{ shownAnsweredCount
                }}<span class="text-muted-foreground">/{{ total }}</span></span
            >
            <span
                v-if="hasOpen"
                class="inline-flex h-4.5 min-w-4.5 shrink-0 items-center justify-center rounded-full bg-primary-subtle px-1 text-sm font-medium text-primary-text tabular-nums"
                :aria-label="
                    $tChoice('inbox.posts.open', conversation.open_count, {
                        count: String(conversation.open_count),
                    })
                "
                >{{ conversation.open_count }}</span
            >
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <InboxTooltip :label="$t('inbox.posts.previous')">
                <Button
                    variant="outline"
                    size="icon"
                    class="rounded-md border-border"
                    :disabled="!hasPrevious"
                    :aria-label="$t('inbox.posts.previous')"
                    data-testid="inbox-post-previous"
                    @click="goToPrevious"
                >
                    <IconChevronUp class="size-4" />
                </Button>
            </InboxTooltip>
            <InboxTooltip :label="$t('inbox.posts.next')">
                <Button
                    variant="outline"
                    size="icon"
                    class="rounded-md border-border"
                    :disabled="!hasNext"
                    :aria-label="$t('inbox.posts.next')"
                    data-testid="inbox-post-next"
                    @click="goToNext"
                >
                    <IconChevronDown class="size-4" />
                </Button>
            </InboxTooltip>
        </div>
    </div>
</template>
