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
import date from '@/date';
import { blank, filled, range } from '@/lib/helpers';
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
                            <TableHead class="h-10 border-r-0 px-5 text-xs">
                                {{ $t('billing.payments.columns.description') }}
                            </TableHead>
                            <TableHead class="h-10 border-r-0 px-4 text-xs">
                                {{ $t('billing.payments.columns.date') }}
                            </TableHead>
                            <TableHead class="h-10 border-r-0 px-4 text-xs">
                                {{ $t('billing.payments.columns.status') }}
                            </TableHead>
                            <TableHead
                                class="h-10 border-r-0 px-4 text-right text-xs"
                            >
                                {{ $t('billing.payments.columns.amount') }}
                            </TableHead>
                            <TableHead class="h-10 w-px border-r-0 px-4">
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
                            class="group last:border-b-0"
                            :data-testid="`billing-payment-${payment.id}`"
                        >
                            <TableCell class="border-r-0 px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                                        aria-hidden="true"
                                    >
                                        <component
                                            :is="KIND_ICONS[payment.kind]"
                                            class="size-4"
                                        />
                                    </span>
                                    <div class="flex min-w-0 flex-col">
                                        <span
                                            class="truncate font-medium whitespace-nowrap text-foreground"
                                            :data-testid="`billing-payment-description-${payment.id}`"
                                        >
                                            {{
                                                $t(
                                                    `billing.payments.descriptions.${payment.description}`,
                                                )
                                            }}
                                        </span>
                                        <span
                                            v-if="filled(payment.number)"
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ payment.number }}
                                        </span>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell
                                class="border-r-0 px-4 py-3.5 whitespace-nowrap text-muted-foreground"
                            >
                                {{ date.formatDayMonthYear(payment.date) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3.5">
                                <Badge
                                    v-if="payment.refunded"
                                    variant="secondary"
                                    :data-testid="`billing-payment-refunded-${payment.id}`"
                                >
                                    {{ $t('billing.payments.refunded') }}
                                </Badge>
                                <Badge v-else variant="success">
                                    {{ $t('billing.payments.paid') }}
                                </Badge>
                            </TableCell>
                            <TableCell
                                class="border-r-0 px-4 py-3.5 text-right font-medium whitespace-nowrap text-foreground tabular-nums"
                            >
                                {{ payment.total }}
                            </TableCell>
                            <TableCell class="border-r-0 py-2 pr-3 pl-1 text-right">
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    as="a"
                                    :href="payment.invoice_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-muted-foreground"
                                    :aria-label="$t('billing.payments.view')"
                                    :title="$t('billing.payments.view')"
                                    :data-testid="`billing-payment-invoice-${payment.id}`"
                                >
                                    <IconArrowUpRight class="size-4" />
                                </Button>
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
