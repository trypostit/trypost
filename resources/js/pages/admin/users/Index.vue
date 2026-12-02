<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import PageTabs from '@/components/PageTabs.vue';
import SettingsSearch from '@/components/settings/SettingsSearch.vue';
import { Avatar } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import type { BadgeVariant } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
import debounce from '@/debounce';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { planName } from '@/lib/admin/users';
import { blank, filled } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import { show as userShow, index as usersIndex } from '@/routes/admin/users';
import type { ScrollPage } from '@/types/admin/shared';
import type { AdminUser, UserPlanFilter, UserStatusFilter } from '@/types/admin/users';

const STATUSES: UserStatusFilter[] = ['all', 'active', 'blocked'];

const STATUS_COPY: Record<UserStatusFilter, { label: string; empty: string }> = {
    all: { label: 'All users', empty: 'No users yet.' },
    active: { label: 'Active', empty: 'No active users.' },
    blocked: { label: 'Blocked', empty: 'No blocked users.' },
};

const PLANS: { value: UserPlanFilter; label: string }[] = [
    { value: 'any', label: 'All plans' },
    { value: 'with_plan', label: 'With plan' },
    { value: 'no_plan', label: 'No plan' },
];

const props = defineProps<{
    users: ScrollPage<AdminUser>;
    filters: { status: UserStatusFilter; plan: UserPlanFilter; search: string };
}>();

const searchQuery = ref(props.filters.search);
const plan = ref<UserPlanFilter>(props.filters.plan);

const searchParam = (): string | null => {
    if (filled(searchQuery.value)) {
        return searchQuery.value;
    }

    return null;
};

const reloadUsers = (status: UserStatusFilter): void => {
    router.get(
        usersIndex.url({ mergeQuery: { status, plan: plan.value, search: searchParam() } }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['users', 'filters'],
            reset: ['users'],
            optimistic: () => ({ filters: { status, plan: plan.value, search: searchQuery.value } }),
        },
    );
};

const search = debounce(() => reloadUsers(props.filters.status), 300);

watch(searchQuery, () => search());

watch(plan, () => reloadUsers(props.filters.status));

const hasNoResults = computed(() => blank(props.users.data));

const emptyMessage = computed((): string => {
    if (filled(props.filters.search)) {
        return 'No users match this search.';
    }

    if (props.filters.plan !== 'any') {
        return 'No users match this filter.';
    }

    return STATUS_COPY[props.filters.status].empty;
});

const planVariant = (user: AdminUser): BadgeVariant => {
    if (user.has_app_access) {
        return 'success';
    }

    return 'secondary';
};
</script>

<template>
    <Head title="Users" />

    <AdminLayout
        title="Users"
        description="Everyone who signed up, newest first."
    >
        <PageTabs
            :model-value="filters.status"
            :tabs="STATUSES"
            test-id-prefix="admin-users-filter"
            class="flex flex-col gap-6"
            @update:model-value="reloadUsers"
        >
            <template #label="{ tab }">{{ STATUS_COPY[tab].label }}</template>
        </PageTabs>

        <div class="flex flex-col gap-3 sm:flex-row">
            <SettingsSearch
                v-model="searchQuery"
                placeholder="Search by name or email"
                class="flex-1"
            />
            <Select v-model="plan">
                <SelectTrigger
                    class="w-full sm:w-40"
                    aria-label="Plan"
                    data-testid="admin-users-plan-filter"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in PLANS"
                        :key="option.value"
                        :value="option.value"
                        :data-testid="`admin-users-plan-${option.value}`"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <EmptyMessage
            v-if="hasNoResults"
            variant="page"
            test-id="admin-users-empty"
        >
            {{ emptyMessage }}
        </EmptyMessage>

        <div
            v-else
            class="overflow-hidden rounded-xl border border-border bg-card"
        >
            <InfiniteScroll
                data="users"
                items-element="#admin-users-body"
                preserve-url
            >
                <div class="overflow-x-auto">
                    <Table data-testid="admin-users">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="h-11 border-r-0 px-4 sm:px-5">
                                    User
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Plan
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Workspaces
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Signed up
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody id="admin-users-body">
                            <TableRow
                                v-for="user in users.data"
                                :key="user.id"
                                class="last:border-b-0"
                                :data-testid="`admin-user-${user.id}`"
                            >
                                <TableCell class="border-r-0 px-4 py-3 sm:px-5">
                                    <Link
                                        :href="userShow.url(user.id)"
                                        class="flex min-w-0 items-center gap-3 rounded-lg outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
                                        :data-testid="`admin-user-link-${user.id}`"
                                    >
                                        <Avatar
                                            :src="user.photo_url"
                                            :name="user.name"
                                            class="size-8 shrink-0 rounded-lg"
                                            fallback-class="bg-primary-subtle text-primary-text text-xs font-medium"
                                        />
                                        <span class="grid min-w-0">
                                            <span
                                                class="truncate text-sm font-emphasis text-foreground hover:underline"
                                                >{{ user.name }}</span
                                            >
                                            <span
                                                class="truncate text-xs text-muted-foreground"
                                                >{{ user.email }}</span
                                            >
                                        </span>
                                    </Link>
                                </TableCell>
                                <TableCell class="border-r-0 px-4 py-3">
                                    <Badge
                                        v-if="filled(user.blocked_at)"
                                        variant="destructive"
                                        :data-testid="`admin-user-blocked-${user.id}`"
                                        >Blocked</Badge
                                    >
                                    <Badge v-else :variant="planVariant(user)">{{
                                        planName(user.plan)
                                    }}</Badge>
                                </TableCell>
                                <TableCell
                                    class="border-r-0 px-4 py-3 tabular-nums"
                                >
                                    {{
                                        formatFullNumber(user.workspaces_count)
                                    }}
                                </TableCell>
                                <TableCell
                                    class="border-r-0 px-4 py-3 text-muted-foreground tabular-nums"
                                >
                                    {{ date.formatDateTime(user.created_at) }}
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
    </AdminLayout>
</template>
