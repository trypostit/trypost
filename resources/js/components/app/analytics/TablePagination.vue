<script setup lang="ts">
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';

const props = defineProps<{
    currentPage: number;
    lastPage: number;
    testIdPrefix: string;
}>();

const emit = defineEmits<{
    change: [page: number];
}>();

type Translate = (key: string, replacements?: Record<string, string>) => string;

const GAP = 'gap' as const;

type PageItem = number | typeof GAP;

const MAX_PAGES_WITHOUT_GAPS = 7;

const pages = computed<PageItem[]>(() => {
    const last = props.lastPage;
    const current = props.currentPage;

    if (last <= MAX_PAGES_WITHOUT_GAPS) {
        return Array.from({ length: last }, (_, index) => index + 1);
    }

    const around = [current - 1, current, current + 1].filter(
        (page) => page > 1 && page < last,
    );
    const items: PageItem[] = [1];

    if (around[0] > 2) {
        items.push(GAP);
    }

    items.push(...around);

    if (around[around.length - 1] < last - 1) {
        items.push(GAP);
    }

    items.push(last);

    return items;
});

const hasPages = computed((): boolean => props.lastPage > 1);
const isFirstPage = computed((): boolean => props.currentPage <= 1);
const isLastPage = computed((): boolean => props.currentPage >= props.lastPage);

const isGap = (page: PageItem): page is typeof GAP => page === GAP;

const isCurrent = (page: number): boolean => page === props.currentPage;

const pageClass = (page: number): string => {
    if (isCurrent(page)) {
        return 'bg-primary-selected text-primary-text hover:bg-primary-selected hover:text-primary-text';
    }

    return 'text-muted-foreground';
};

const ariaCurrent = (page: number): 'page' | undefined => {
    if (isCurrent(page)) {
        return 'page';
    }

    return undefined;
};

const pageLabel = (translate: Translate, page: number): string =>
    translate('analytics.channel.pagination.page', { page: String(page) });

const goToPage = (page: number): void => {
    if (page >= 1 && page <= props.lastPage && !isCurrent(page)) {
        emit('change', page);
    }
};

const goToPreviousPage = (): void => {
    goToPage(props.currentPage - 1);
};

const goToNextPage = (): void => {
    goToPage(props.currentPage + 1);
};
</script>

<template>
    <nav
        v-if="hasPages"
        class="flex items-center justify-center gap-1 border-t border-border px-4 py-3"
        :aria-label="$t('analytics.channel.pagination.label')"
        :data-testid="`${testIdPrefix}-pagination`"
    >
        <Button
            variant="ghost"
            size="icon-xs"
            class="text-muted-foreground"
            :disabled="isFirstPage"
            :aria-label="$t('analytics.channel.pagination.previous')"
            :data-testid="`${testIdPrefix}-page-previous`"
            @click="goToPreviousPage"
        >
            <IconChevronLeft aria-hidden="true" />
        </Button>
        <template v-for="(page, index) in pages" :key="`${page}-${index}`">
            <span
                v-if="isGap(page)"
                class="inline-flex h-6 min-w-6 items-center justify-center text-sm text-muted-foreground"
                aria-hidden="true"
                >…</span
            >
            <Button
                v-else
                variant="ghost"
                size="icon-xs"
                class="w-auto min-w-6 px-1.5 tabular-nums"
                :class="pageClass(page)"
                :aria-current="ariaCurrent(page)"
                :aria-label="pageLabel($t, page)"
                :data-testid="`${testIdPrefix}-page-${page}`"
                @click="goToPage(page)"
            >
                {{ page }}
            </Button>
        </template>
        <Button
            variant="ghost"
            size="icon-xs"
            class="text-muted-foreground"
            :disabled="isLastPage"
            :aria-label="$t('analytics.channel.pagination.next')"
            :data-testid="`${testIdPrefix}-page-next`"
            @click="goToNextPage"
        >
            <IconChevronRight aria-hidden="true" />
        </Button>
    </nav>
</template>
