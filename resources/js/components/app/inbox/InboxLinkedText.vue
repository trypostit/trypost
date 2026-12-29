<script setup lang="ts">
import { computed } from 'vue';

import { textParts } from '@/lib/app/inbox/links';

const props = defineProps<{
    text: string;
}>();

const parts = computed(() => textParts(props.text));
</script>

<template>
    <span>
        <template v-for="(part, index) in parts" :key="index">
            <a
                v-if="part.href"
                :href="part.href"
                target="_blank"
                rel="noopener noreferrer"
                class="wrap-anywhere text-primary-text hover:underline"
                data-testid="inbox-message-link"
                @click.stop
                >{{ part.text }}</a
            >
            <template v-else>{{ part.text }}</template>
        </template>
    </span>
</template>
