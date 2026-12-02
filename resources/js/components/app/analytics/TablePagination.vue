<script setup lang="ts">
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import {
    PaginationEllipsis,
    PaginationList,
    PaginationListItem,
    PaginationNext,
    PaginationPrev,
    PaginationRoot,
} from 'reka-ui';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';

const page = defineModel<number>('page', { required: true });

const props = defineProps<{
    lastPage: number;
    testIdPrefix: string;
}>();

const hasPages = computed((): boolean => props.lastPage > 1);

type PaginationItem = { type: 'page'; value: number } | { type: 'ellipsis' };

const isPage = (item: PaginationItem): item is { type: 'page'; value: number } => item.type === 'page';
</script>

<template>
    <PaginationRoot
        v-if="hasPages"
        v-model:page="page"
        :total="lastPage"
        :items-per-page="1"
        :sibling-count="1"
        show-edges
        class="border-t border-border px-4 py-3"
        :aria-label="$t('analytics.channel.pagination.label')"
        :data-testid="`${testIdPrefix}-pagination`"
    >
        <PaginationList v-slot="{ items }" class="flex items-center justify-center gap-1">
            <PaginationPrev as-child>
                <Button
                    variant="ghost"
                    size="icon-xs"
                    class="text-muted-foreground"
                    :aria-label="$t('analytics.channel.pagination.previous')"
                    :data-testid="`${testIdPrefix}-page-previous`"
                >
                    <IconChevronLeft aria-hidden="true" />
                </Button>
            </PaginationPrev>
            <template v-for="(item, index) in items" :key="index">
                <PaginationListItem v-if="isPage(item)" :value="item.value" as-child>
                    <Button
                        variant="ghost"
                        size="icon-xs"
                        class="w-auto min-w-6 px-1.5 text-muted-foreground tabular-nums data-selected:bg-primary-selected data-selected:text-primary-text data-selected:hover:bg-primary-selected data-selected:hover:text-primary-text"
                        :aria-label="$t('analytics.channel.pagination.page', { page: String(item.value) })"
                        :data-testid="`${testIdPrefix}-page-${item.value}`"
                    >
                        {{ item.value }}
                    </Button>
                </PaginationListItem>
                <PaginationEllipsis v-else class="inline-flex h-6 min-w-6 items-center justify-center text-sm text-muted-foreground">
                    …
                </PaginationEllipsis>
            </template>
            <PaginationNext as-child>
                <Button
                    variant="ghost"
                    size="icon-xs"
                    class="text-muted-foreground"
                    :aria-label="$t('analytics.channel.pagination.next')"
                    :data-testid="`${testIdPrefix}-page-next`"
                >
                    <IconChevronRight aria-hidden="true" />
                </Button>
            </PaginationNext>
        </PaginationList>
    </PaginationRoot>
</template>
