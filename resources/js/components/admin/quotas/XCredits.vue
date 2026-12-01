<script setup lang="ts">
import { computed } from 'vue';

import AdminStatGrid from '@/components/admin/shared/AdminStatGrid.vue';
import date from '@/date';
import { formatDollars } from '@/lib/admin/money';
import { filled } from '@/lib/helpers';
import type { AdminXCredits } from '@/types/admin/quotas';
import type { AdminStat } from '@/types/admin/shared';

const props = defineProps<{
    credits: AdminXCredits;
}>();

const creditStats = computed((): AdminStat[] => [
    {
        key: 'x-total-balance',
        label: 'Credit balance',
        value: formatDollars(props.credits.total_balance),
        hint: 'Prepaid plus free, never below zero',
    },
    {
        key: 'x-prepaid-balance',
        label: 'Prepaid',
        value: formatDollars(props.credits.prepaid_balance),
        hint: 'Below zero when paid usage overdrew it',
    },
    {
        key: 'x-free-balance',
        label: 'Free credits',
        value: formatDollars(props.credits.free_balance),
        hint: 'Left across unexpired free grants',
    },
]);

const hasFreeGrants = computed(() => filled(props.credits.free_grants));

const grantExpiry = (expiresAt: string | null): string => {
    if (filled(expiresAt)) {
        return `Expires ${date.formatDate(expiresAt)}`;
    }

    return 'No expiry';
};
</script>

<template>
    <div>
        <AdminStatGrid :stats="creditStats" data-testid="admin-quota-x-credits" />
        <ul
            v-if="hasFreeGrants"
            class="divide-y divide-border border-t border-border"
            data-testid="admin-quota-x-grants"
        >
            <li
                v-for="(grant, index) in credits.free_grants"
                :key="index"
                class="flex items-center justify-between px-4 py-2.5 text-sm sm:px-5"
            >
                <span class="text-foreground">Free grant</span>
                <span class="flex items-center gap-3 tabular-nums">
                    <span class="text-muted-foreground">{{ grantExpiry(grant.expires_at) }}</span>
                    <span class="text-foreground">{{ formatDollars(grant.amount) }}</span>
                </span>
            </li>
        </ul>
    </div>
</template>
