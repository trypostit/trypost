<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import { Badge } from '@/components/ui/badge';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useActiveUrl } from '@/composables/useActiveUrl';
import type { MainNavItem } from '@/types/app/navigation';

defineProps<{
    items: MainNavItem[];
    label?: string;
}>();

const { urlIsActive } = useActiveUrl();

const highlightsCount = (item: MainNavItem): boolean => {
    if (!item.countHighlighted) {
        return false;
    }

    return (item.count ?? 0) > 0;
};
</script>

<template>
    <SidebarGroup class="px-4 py-0 group-data-[collapsible=icon]:px-2.5">
        <SidebarGroupLabel v-if="label">
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.titleKey">
                <SidebarMenuButton
                    as-child
                    :is-active="urlIsActive(item.activePattern ?? item.href, { exact: item.exact, exclude: item.excludeActive })"
                    :tooltip="$t(item.titleKey)"
                >
                    <Link :href="item.href" :data-testid="`nav-${item.href}`">
                        <component :is="item.icon" />
                        <span>{{ $t(item.titleKey) }}</span>
                    </Link>
                </SidebarMenuButton>
                <SidebarMenuBadge
                    v-if="item.count !== undefined"
                    :class="{ 'min-w-5 bg-primary-subtle px-1.5 text-primary-text': highlightsCount(item) }"
                    :data-testid="item.countTestId"
                >
                    {{ item.count }}
                </SidebarMenuBadge>
                <Badge
                    v-else-if="item.badge"
                    variant="secondary"
                    :data-testid="`nav-badge-${item.href}`"
                    class="pointer-events-none absolute top-1/2 end-2 h-5 -translate-y-1/2 px-1.5 group-data-[collapsible=icon]:hidden"
                >
                    {{ item.badge }}
                </Badge>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
