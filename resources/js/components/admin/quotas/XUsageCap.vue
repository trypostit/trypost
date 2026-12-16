<script setup lang="ts">
import { computed } from 'vue';

import QuotaBar from '@/components/admin/quotas/QuotaBar.vue';
import { joinFilled } from '@/lib/admin/format';
import { filled, isNumber } from '@/lib/helpers';
import type { AdminXUsage } from '@/types/admin/quotas';

const props = defineProps<{
    usage: AdminXUsage;
}>();

const capResetLabel = (day: number | null): string | null => {
    if (isNumber(day)) {
        return `Resets on day ${day} of the month`;
    }

    return null;
};

const projectLabel = (projectId: string | null): string | null => {
    if (filled(projectId)) {
        return `Project ${projectId}`;
    }

    return null;
};

const capSubtitle = computed((): string =>
    joinFilled([capResetLabel(props.usage.cap_reset_day), projectLabel(props.usage.project_id)]),
);
</script>

<template>
    <div class="flex flex-col gap-2 border-t border-border px-4 py-5 sm:px-5">
        <QuotaBar
            label="Posts read this billing cycle"
            :used="usage.project_usage"
            :limit="usage.project_cap"
            test-id="admin-quota-x-usage"
        />
        <p v-if="filled(capSubtitle)" class="text-xs text-muted-foreground">
            {{ capSubtitle }}
        </p>
    </div>
</template>
