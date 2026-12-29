<script setup lang="ts">
import { computed } from 'vue';

import { cannedResponseSegments } from '@/lib/app/cannedResponses';

const props = defineProps<{
    content: string;
    testId: string;
}>();

const segments = computed(() => cannedResponseSegments(props.content));
</script>

<template>
    <span>
        <template v-for="(segment, index) in segments" :key="index">
            <span
                v-if="segment.isVariable"
                class="rounded-sm bg-primary-subtle box-decoration-clone text-primary-text ring-2 ring-primary-subtle"
                :data-testid="`${testId}-highlight`"
                >{{ segment.text }}</span
            >
            <template v-else>{{ segment.text }}</template>
        </template>
    </span>
</template>
