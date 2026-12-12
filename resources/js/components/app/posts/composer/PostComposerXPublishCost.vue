<script setup lang="ts">
import { computed } from 'vue';

import { formatMicros } from '@/lib/app/micros';

const props = defineProps<{
    costMicros: number;
}>();

const cost = computed((): string => formatMicros(props.costMicros));
</script>

<template>
    <span
        class="ms-auto text-xs text-muted-foreground"
        data-testid="x-publish-cost"
    >
        {{ $t('posts.form.x_balance.cost', { cost }) }}
    </span>
</template>
