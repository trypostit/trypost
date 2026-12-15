<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { IconEye, IconLock, IconLockOpen } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import BlockUserDialog from '@/components/admin/users/BlockUserDialog.vue';
import UserActivityTab from '@/components/admin/users/profile/UserActivityTab.vue';
import UserBillingTab from '@/components/admin/users/profile/UserBillingTab.vue';
import UserIntegrationsTab from '@/components/admin/users/profile/UserIntegrationsTab.vue';
import UserOverviewTab from '@/components/admin/users/profile/UserOverviewTab.vue';
import UserPostsTab from '@/components/admin/users/profile/UserPostsTab.vue';
import UserWorkspacesTab from '@/components/admin/users/profile/UserWorkspacesTab.vue';
import UserAlert from '@/components/admin/users/UserAlert.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { planName } from '@/lib/admin/users';
import { blank, filled } from '@/lib/helpers';
import { destroy as blockDestroy } from '@/routes/admin/users/block';
import { store as startImpersonation } from '@/routes/admin/users/impersonation';
import type { AdminStat } from '@/types/admin/shared';
import type {
    AdminAccountBilling,
    AdminUser,
    AdminUserProfileData,
} from '@/types/admin/users';

type AdminUserTab = keyof AdminUserProfileData;

const TAB_LABELS: Record<AdminUserTab, string> = {
    overview: 'Overview',
    workspaces: 'Workspaces and channels',
    posts: 'Posts',
    integrations: 'Integrations',
    billing: 'Billing',
    activity: 'Activity',
};

const TABS: AdminUserTab[] = [
    'overview',
    'workspaces',
    'posts',
    'integrations',
    'billing',
    'activity',
];

const props = defineProps<
    { user: AdminUser; tab: string } & AdminUserProfileData
>();

const isLoading = (tab: AdminUserTab): boolean => blank(props[tab]);

const billingDetails = computed((): AdminAccountBilling | null => {
    if (!filled(props.billing)) {
        return null;
    }

    if (props.billing.account === null) {
        return null;
    }

    return props.billing;
});

const isBlocked = computed(() => filled(props.user.blocked_at));
const blockedSince = computed(
    (): string => `Blocked since ${date.formatDateTime(props.user.blocked_at)}`,
);
const canAct = computed(() => !props.user.can_access_admin);

const facts = computed((): AdminStat[] => [
    {
        key: 'user-plan',
        label: 'Plan',
        value: planName(props.user.plan),
        hint: accessLabel.value,
    },
    {
        key: 'user-role',
        label: 'Role',
        value: roleLabel.value,
        hint: 'In the account',
    },
    {
        key: 'user-signed-up',
        label: 'Signed up',
        value: date.formatDate(props.user.created_at),
        hint: date.diffForHumans(props.user.created_at),
    },
    { key: 'user-email', label: 'Email', value: emailLabel.value },
]);

const accessLabel = computed((): string => {
    if (props.user.has_app_access) {
        return 'Has app access';
    }

    return 'No app access';
});

const roleLabel = computed((): string => {
    if (props.user.is_owner) {
        return 'Owner';
    }

    return 'Member';
});

const emailLabel = computed((): string => {
    if (props.user.email_verified) {
        return 'Verified';
    }

    return 'Not verified';
});

const impersonation = useForm({});
const unblocking = useForm({});
const blockDialogOpen = ref(false);

const viewAs = (): void => {
    impersonation.post(startImpersonation.url(props.user.id));
};

const openBlockDialog = (): void => {
    blockDialogOpen.value = true;
};

const unblock = (): void => {
    unblocking.delete(blockDestroy.url(props.user.id), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="user.name" />

    <AdminLayout :title="user.name" :description="user.email">
        <template v-if="canAct" #actions>
            <Button
                v-if="isBlocked"
                variant="outline"
                data-testid="admin-unblock-user"
                :loading="unblocking.processing"
                @click="unblock"
            >
                <IconLockOpen class="size-4" />
                Unblock
            </Button>
            <template v-else>
                <Button
                    variant="outline"
                    data-testid="admin-impersonate-user"
                    :loading="impersonation.processing"
                    @click="viewAs"
                >
                    <IconEye class="size-4" />
                    View as user
                </Button>
                <Button
                    variant="destructive"
                    data-testid="admin-block-user"
                    @click="openBlockDialog"
                >
                    <IconLock class="size-4" />
                    Block
                </Button>
            </template>
        </template>

        <div class="flex flex-col gap-8" data-testid="admin-user">
            <UserAlert
                v-if="isBlocked"
                :title="blockedSince"
                data-testid="admin-user-blocked"
            >
                {{ user.blocked_reason }}
            </UserAlert>

            <div
                class="overflow-hidden rounded-xl border border-border bg-card"
                data-testid="admin-user-facts"
            >
                <StatGrid :stats="facts" flush-top />
            </div>

            <PageTabs
                :model-value="tab"
                :tabs="TABS"
                test-id-prefix="admin-user-tab"
                class="flex flex-col gap-8"
                keeps-tab-in-url
                loads-tab-props
            >
                <template #label="{ tab }">{{ TAB_LABELS[tab] }}</template>
                <template #default="{ tab: openTab }">
                    <div
                        v-if="isLoading(openTab)"
                        class="flex flex-col gap-4"
                        aria-busy="true"
                        data-testid="admin-user-tab-loading"
                    >
                        <Skeleton class="h-28 w-full rounded-xl" />
                        <Skeleton class="h-48 w-full rounded-xl" />
                        <Skeleton class="h-48 w-full rounded-xl" />
                    </div>
                    <template v-else>
                        <TabsContent value="overview">
                            <UserOverviewTab :data="overview" />
                        </TabsContent>
                        <TabsContent value="workspaces">
                            <UserWorkspacesTab
                                v-if="filled(workspaces)"
                                :data="workspaces"
                            />
                        </TabsContent>
                        <TabsContent value="posts">
                            <UserPostsTab v-if="filled(posts)" :data="posts" />
                        </TabsContent>
                        <TabsContent value="integrations">
                            <UserIntegrationsTab
                                v-if="filled(integrations)"
                                :data="integrations"
                            />
                        </TabsContent>
                        <TabsContent value="billing">
                            <UserBillingTab
                                v-if="filled(billingDetails)"
                                :data="billingDetails"
                                :user-id="user.id"
                                :user-name="user.name"
                            />
                            <EmptyMessage
                                v-else
                                test-id="admin-user-billing-no-account"
                            >
                                This user has no account.
                            </EmptyMessage>
                        </TabsContent>
                        <TabsContent value="activity">
                            <UserActivityTab
                                v-if="filled(activity)"
                                :data="activity"
                            />
                        </TabsContent>
                    </template>
                </template>
            </PageTabs>
        </div>
    </AdminLayout>

    <BlockUserDialog
        v-if="canAct"
        v-model:open="blockDialogOpen"
        :user-id="user.id"
        :user-name="user.name"
    />
</template>
