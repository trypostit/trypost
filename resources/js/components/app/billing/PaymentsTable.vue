<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import {
    IconArrowUpRight,
    IconFileText,
    IconRepeat,
    IconWallet,
} from '@tabler/icons-vue';
import { computed, type Component } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableLoadMore,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import date from '@/date';
import { blank, range } from '@/lib/helpers';
import type { PaymentKind, PaymentPage } from '@/types/app/payment';

const KIND_ICONS: Record<PaymentKind, Component> = {
    subscription: IconRepeat,
    wallet: IconWallet,
};

const props = defineProps<{
    payments: PaymentPage | undefined;
}>();

const hasNoPayments = computed((): boolean => blank(props.payments?.data));
</script>

<template>
    <div
        v-if="!payments"
        class="flex flex-col gap-2"
        aria-busy="true"
        data-testid="billing-payments-loading"
    >
        <Skeleton
            v-for="row in range(1, 3)"
            :key="row"
            class="h-11 w-full rounded-xl"
        />
    </div>

    <div
        v-else-if="hasNoPayments"
        class="rounded-xl border border-border bg-card"
    >
        <EmptyState
            :icon="IconFileText"
            :title="$t('billing.payments.empty_title')"
            :description="$t('billing.payments.empty_description')"
            data-testid="billing-payments-empty"
        />
    </div>

    <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
        <InfiniteScroll
            data="payments"
            items-element="#billing-payments-body"
            preserve-url
        >
            <div class="overflow-x-auto">
                <Table data-testid="billing-payments">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="h-11 border-r-0 px-4 sm:px-5">
                                {{ $t('billing.payments.columns.date') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4">
                                {{ $t('billing.payments.columns.type') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4">
                                {{ $t('billing.payments.columns.amount') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4">
                                {{ $t('billing.payments.columns.status') }}
                            </TableHead>
                            <TableHead class="h-11 w-14 border-r-0 px-4">
                                <span class="sr-only">
                                    {{ $t('billing.payments.view') }}
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody id="billing-payments-body">
                        <TableRow
                            v-for="payment in payments.data"
                            :key="payment.id"
                            class="last:border-b-0"
                            :data-testid="`billing-payment-${payment.id}`"
                        >
                            <TableCell
                                class="border-r-0 px-4 py-3 font-emphasis text-foreground sm:px-5"
                            >
                                {{ date.formatDate(payment.date) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3">
                                <span
                                    class="flex items-center gap-2 whitespace-nowrap text-foreground"
                                    :data-testid="`billing-payment-kind-${payment.id}`"
                                >
                                    <component
                                        :is="KIND_ICONS[payment.kind]"
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {{ $t(`billing.payments.kinds.${payment.kind}`) }}
                                </span>
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 tabular-nums">
                                {{ payment.total }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3">
                                <Badge variant="success">
                                    {{ $t('billing.payments.paid') }}
                                </Badge>
                            </TableCell>
                            <TableCell class="border-r-0 px-2 py-2 text-right">
                                <TooltipProvider :delay-duration="200">
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                as="a"
                                                :href="payment.invoice_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="text-muted-foreground"
                                                :aria-label="$t('billing.payments.view')"
                                                :data-testid="`billing-payment-invoice-${payment.id}`"
                                            >
                                                <IconArrowUpRight class="size-4" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            {{ $t('billing.payments.view') }}
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <template #next="{ loading }">
                <TableLoadMore v-if="loading" />
            </template>
        </InfiniteScroll>
    </div>
</template>
