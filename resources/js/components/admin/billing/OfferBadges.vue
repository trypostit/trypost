<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

defineProps<{
    offers: string[];
}>();
</script>

<template>
    <span class="flex flex-wrap gap-1">
        <Badge v-for="offer in offers" :key="offer" variant="secondary" class="font-mono">{{ offer }}</Badge>
    </span>
</template>
