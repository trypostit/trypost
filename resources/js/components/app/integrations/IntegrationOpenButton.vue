<script setup lang="ts">
import { IconArrowUpRight } from '@tabler/icons-vue';

import { Button } from '@/components/ui/button';

withDefaults(
    defineProps<{
        name: string;
        href?: string;
        variant?: 'default' | 'outline';
    }>(),
    { variant: 'default' },
);
</script>

<template>
    <Button
        as="a"
        :href="href"
        :variant="variant"
        target="_blank"
        rel="noopener noreferrer"
        data-testid="integration-open"
    >
        {{ $t('mcp.dialog.open', { client: name }) }}
        <IconArrowUpRight class="size-4 rtl:-scale-x-100" />
    </Button>
</template>
