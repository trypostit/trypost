<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconArrowRight } from '@tabler/icons-vue';

import { Button } from '@/components/ui/button';

defineProps<{
    href: string;
    label: string;
}>();
</script>

<template>
    <Button variant="ghost" size="sm" as-child>
        <Link :href="href">
            {{ label }}
            <IconArrowRight class="size-4" />
        </Link>
    </Button>
</template>
