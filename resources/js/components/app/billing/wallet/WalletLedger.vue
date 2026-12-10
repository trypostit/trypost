<script setup lang="ts">
import { InfiniteScroll, Link } from '@inertiajs/vue3';
import { IconReceipt } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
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
import { transactionLabel } from '@/lib/app/walletLedger';
import { blank } from '@/lib/helpers';
import { edit as editPost } from '@/routes/app/posts';
import type { WalletLedger } from '@/types/app/wallet';

const props = defineProps<{
    ledger: WalletLedger | undefined;
}>();

const hasNoTransactions = computed((): boolean => blank(props.ledger?.data));
</script>

<template>
    <div
        v-if="!ledger"
        class="flex flex-col gap-2"
        aria-busy="true"
        data-testid="wallet-ledger-loading"
    >
        <Skeleton class="h-11 w-full rounded-xl" />
        <Skeleton class="h-11 w-full rounded-xl" />
        <Skeleton class="h-11 w-full rounded-xl" />
    </div>

    <div
        v-else-if="hasNoTransactions"
        class="rounded-xl border border-border bg-card"
    >
        <EmptyState
            :icon="IconReceipt"
            :title="$t('billing.wallet.ledger.empty_title')"
            :description="$t('billing.wallet.ledger.empty_description')"
            data-testid="wallet-ledger-empty"
        />
    </div>

    <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
        <InfiniteScroll
            data="balance"
            items-element="#wallet-ledger-body"
            preserve-url
        >
            <div class="overflow-x-auto">
                <Table data-testid="wallet-ledger">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="h-11 border-r-0 px-4 sm:px-5">
                                {{ $t('billing.wallet.ledger.columns.date') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4">
                                {{ $t('billing.wallet.ledger.columns.description') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4 text-right">
                                {{ $t('billing.wallet.ledger.columns.amount') }}
                            </TableHead>
                            <TableHead class="h-11 border-r-0 px-4 text-right sm:px-5">
                                {{ $t('billing.wallet.ledger.columns.balance') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody id="wallet-ledger-body">
                        <TableRow
                            v-for="transaction in ledger.data"
                            :key="transaction.id"
                            class="last:border-b-0"
                            data-testid="wallet-ledger-row"
                        >
                            <TableCell
                                class="border-r-0 px-4 py-3 whitespace-nowrap text-muted-foreground sm:px-5"
                            >
                                {{ date.formatDateTime(transaction.created_at) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 text-foreground">
                                <Link
                                    v-if="transaction.post_id"
                                    :href="editPost.url(transaction.post_id)"
                                    class="underline-offset-4 hover:underline"
                                    data-testid="wallet-ledger-post-link"
                                >
                                    {{ transactionLabel(transaction, $t) }}
                                </Link>
                                <template v-else>
                                    {{ transactionLabel(transaction, $t) }}
                                </template>
                            </TableCell>
                            <TableCell
                                class="border-r-0 px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ transaction.amount }}
                            </TableCell>
                            <TableCell
                                class="border-r-0 px-4 py-3 text-right whitespace-nowrap text-muted-foreground tabular-nums sm:px-5"
                            >
                                {{ transaction.balance_after }}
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
