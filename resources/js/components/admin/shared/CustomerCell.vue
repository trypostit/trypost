<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

import { customerName } from '@/lib/admin/users';

const props = defineProps<{
    name: string | null;
    /** Null once the user was deleted. */
    href: string | null;
    detail: string | null;
}>();

const shownName = computed(() => customerName(props.name));
</script>

<template>
    <div class="grid min-w-0">
        <Link
            v-if="href"
            :href="href"
            class="truncate text-sm font-emphasis text-foreground hover:underline"
            >{{ shownName }}</Link
        >
        <span v-else class="truncate text-sm text-muted-foreground">{{ shownName }}</span>
        <span v-if="detail" class="truncate text-xs text-muted-foreground">{{ detail }}</span>
    </div>
</template>
