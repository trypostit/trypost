<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconLayoutSidebar, IconList } from '@tabler/icons-vue';
import { computed } from 'vue';

import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { useAtLeastBreakpoint } from '@/composables/useBreakpoint';
import { inboxViewUrl } from '@/lib/app/inbox/filters';
import { type InboxFilters, InboxView } from '@/types/app/inbox';

const props = defineProps<{
    view: InboxView;
    filters: InboxFilters;
}>();

const showsLabels = useAtLeastBreakpoint('sm');

const views = computed(() => [
    {
        key: InboxView.Post,
        label: 'inbox.views.post',
        icon: IconLayoutSidebar,
        href: inboxViewUrl(InboxView.Post, props.filters),
    },
    {
        key: InboxView.List,
        label: 'inbox.views.list',
        icon: IconList,
        href: inboxViewUrl(InboxView.List, props.filters),
    },
]);

const isCurrent = (key: InboxView): boolean => props.view === key;

const ariaCurrent = (key: InboxView): 'page' | undefined => {
    if (isCurrent(key)) {
        return 'page';
    }

    return undefined;
};

const optionClass = (key: InboxView): string => {
    if (isCurrent(key)) {
        return 'bg-primary-selected text-primary-text';
    }

    return 'text-foreground hover:bg-accent';
};
</script>

<template>
    <nav
        class="inline-flex h-8 items-center gap-1 rounded-lg border border-border-strong bg-card p-[3px]"
        :aria-label="$t('inbox.views.label')"
    >
        <InboxTooltip
            v-for="option in views"
            :key="option.key"
            :label="$t(option.label)"
            :disabled="showsLabels"
        >
            <Link
                :href="option.href"
                :aria-label="$t(option.label)"
                :aria-current="ariaCurrent(option.key)"
                :data-testid="`inbox-view-${option.key}`"
                class="inline-flex h-6 items-center justify-center gap-1 rounded-md border border-transparent px-2 text-sm font-medium transition-control"
                :class="optionClass(option.key)"
            >
                <component :is="option.icon" class="size-4" />
                <span class="hidden sm:inline" aria-hidden="true">{{
                    $t(option.label)
                }}</span>
            </Link>
        </InboxTooltip>
    </nav>
</template>
