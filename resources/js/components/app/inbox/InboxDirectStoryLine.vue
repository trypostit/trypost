<script setup lang="ts">
import { IconAt, IconHistory } from '@tabler/icons-vue';
import { computed } from 'vue';

import { safeHref } from '@/lib/app/safeHref';
import {
    InboxDirectMessageContentType,
    type InboxStoryContent,
} from '@/types/app/inbox';

const props = defineProps<{
    story: InboxStoryContent;
}>();

interface StoryLine {
    labelKey: string;
    testId: string;
}

const STORY_LINES: Record<InboxStoryContent['type'], StoryLine> = {
    [InboxDirectMessageContentType.StoryReply]: {
        labelKey: 'inbox.direct_messages.content.story_reply',
        testId: 'inbox-direct-message-story-reply',
    },
    [InboxDirectMessageContentType.StoryMention]: {
        labelKey: 'inbox.direct_messages.content.story_mention',
        testId: 'inbox-direct-message-story-mention',
    },
};

const storyLine = computed((): StoryLine => STORY_LINES[props.story.type]);

const storyUrl = computed(() => safeHref(props.story.url));

const isStoryReply = computed(
    () => props.story.type === InboxDirectMessageContentType.StoryReply,
);
</script>

<template>
    <span
        class="flex flex-wrap items-center gap-x-2 gap-y-1 px-1 text-xs leading-4.5 text-muted-foreground"
        :data-testid="storyLine.testId"
    >
        <span class="flex items-center gap-1">
            <IconHistory v-if="isStoryReply" class="size-3.5 shrink-0" />
            <IconAt v-else class="size-3.5 shrink-0" />
            {{ $t(storyLine.labelKey) }}
        </span>
        <a
            v-if="storyUrl"
            :href="storyUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="text-primary-text hover:underline"
            >{{ $t('inbox.direct_messages.content.view_story') }}</a
        >
    </span>
</template>
