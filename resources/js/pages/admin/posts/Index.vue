<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { IconLayoutGrid } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import ErrorCategoryFilter from '@/components/admin/posts/ErrorCategoryFilter.vue';
import FailedPostsTab from '@/components/admin/posts/FailedPostsTab.vue';
import PostsInsightsTab from '@/components/admin/posts/PostsInsightsTab.vue';
import PublishedPostsTab from '@/components/admin/posts/PublishedPostsTab.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import NetworkFilter from '@/components/NetworkFilter.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { filled } from '@/lib/helpers';
import { index as postsIndex } from '@/routes/admin/posts';
import type { AdminFailedPost, AdminPublishedPost, AdminPublishingStats, ErrorCategoryCount } from '@/types/admin/posts';
import type { AdminRangeProps, ScrollPage } from '@/types/admin/shared';
import type { AnalyticsFilters } from '@/types/analytics';
import type { ErrorCategory } from '@/types/error-category';
import type { PlatformValue } from '@/types/platform';

type PostsTab = 'insights' | 'published' | 'failed';

const TABS: PostsTab[] = ['insights', 'published', 'failed'];

const TAB_LABELS: Record<PostsTab, string> = {
    insights: 'Insights',
    published: 'Published',
    failed: 'Failed',
};

const props = defineProps<
    AdminRangeProps & {
        tab: string;
        insights?: AdminPublishingStats;
        published?: ScrollPage<AdminPublishedPost>;
        failed?: ScrollPage<AdminFailedPost>;
        categories: ErrorCategoryCount[];
        alarmingFailureRate: number;
        networks: PlatformValue[];
        filters: AnalyticsFilters & { networks: PlatformValue[]; categories: ErrorCategory[] };
    }
>();

const openTab = computed((): PostsTab => {
    const open = TABS.find((tab) => tab === props.tab);

    if (filled(open)) {
        return open;
    }

    return 'insights';
});

const selectedNetworks = ref<PlatformValue[]>([...props.filters.networks]);
const selectedCategories = ref<ErrorCategory[]>([...props.filters.categories]);

const filterQuery = computed(
    (): Record<string, string[]> => ({
        networks: selectedNetworks.value,
        categories: selectedCategories.value,
    }),
);

const reloadList = (list: PostsTab, extra: string[]): void => {
    router.get(postsIndex.url({ mergeQuery: filterQuery.value }), {}, {
        only: [list, 'filters', ...extra],
        reset: [list],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const reloadForNetworks = (): void => {
    reloadList(openTab.value, ['categories']);
};

const reloadForCategories = (): void => {
    reloadList('failed', []);
};

watch(selectedNetworks, reloadForNetworks, { deep: true });
watch(selectedCategories, reloadForCategories, { deep: true });

const showsCategories = computed((): boolean => openTab.value === 'failed');

const rangeSubtitle = computed((): string =>
    date.formatDayMonthYearRange(props.range),
);
</script>

<template>
    <Head title="Posts" />

    <AdminLayout
        title="Posts"
        description="What TryPost sent to the networks, across every workspace."
    >
        <PageTabs
            :model-value="tab"
            :tabs="TABS"
            test-id-prefix="admin-posts-tab"
            class="flex flex-col gap-6"
            data-testid="admin-posts"
            keeps-tab-in-url
            loads-tab-props
        >
            <template #label="{ tab: value }">{{ TAB_LABELS[value] }}</template>

            <template #actions>
                <ErrorCategoryFilter
                    v-if="showsCategories"
                    v-model="selectedCategories"
                    :categories="categories"
                />
                <NetworkFilter
                    v-model="selectedNetworks"
                    :networks="networks"
                    test-id="admin-posts-network"
                    sheet-below-sm
                >
                    <template #icon>
                        <IconLayoutGrid class="size-4" />
                    </template>
                </NetworkFilter>
            </template>

            <TabsContent value="insights" class="flex flex-col gap-6">
                <div class="-mt-2">
                    <AnalyticsRangePresets
                        :presets="ranges"
                        :filters="filters"
                        :bounds="bounds"
                        :url="postsIndex.url()"
                        :range="range"
                        :keep="filterQuery"
                    />
                </div>
                <PostsInsightsTab
                    v-if="filled(insights)"
                    :stats="insights"
                    :alarming-failure-rate="alarmingFailureRate"
                    :networks="selectedNetworks"
                    :subtitle="rangeSubtitle"
                />
                <Skeleton
                    v-else
                    class="h-96 w-full rounded-xl"
                    data-testid="admin-publishing-loading"
                />
            </TabsContent>

            <TabsContent value="published">
                <PublishedPostsTab :posts="published" :filters="filters" />
            </TabsContent>

            <TabsContent value="failed">
                <FailedPostsTab :posts="failed" :filters="filters" />
            </TabsContent>
        </PageTabs>
    </AdminLayout>
</template>
