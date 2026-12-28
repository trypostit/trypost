<script setup lang="ts">
import type { Component } from 'vue';
import { computed } from 'vue';

import InboxCommentsIllustration from '@/components/app/inbox/InboxCommentsIllustration.vue';
import InboxMentionsIllustration from '@/components/app/inbox/InboxMentionsIllustration.vue';
import InboxMessagesIllustration from '@/components/app/inbox/InboxMessagesIllustration.vue';
import type { InboxTab } from '@/types/app/inbox';

const props = defineProps<{
    tab: InboxTab;
}>();

const ILLUSTRATIONS: Record<InboxTab, Component> = {
    comments: InboxCommentsIllustration,
    mentions: InboxMentionsIllustration,
    messages: InboxMessagesIllustration,
};

const illustration = computed((): Component => ILLUSTRATIONS[props.tab]);

const testId = computed(
    (): string => `inbox-listening-illustration-${props.tab}`,
);
</script>

<template>
    <component :is="illustration" :data-testid="testId" />
</template>
