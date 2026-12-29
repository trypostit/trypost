<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    IconCalendarEvent,
    IconChevronDown,
    IconGripVertical,
    IconMessages,
    IconPlus,
    IconTrendingUp,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import {
    SidebarGroupAction,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useActiveChannel } from '@/composables/app/useActiveChannel';
import { useFeatureFlag } from '@/composables/app/useFeatureFlag';
import { openPostComposer } from '@/composables/app/useGlobalPostComposer';
import { useInboxCounts } from '@/composables/app/useInboxCounts';
import { usePublishView } from '@/composables/app/usePublishView';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { useActiveUrl } from '@/composables/useActiveUrl';
import { inbox, insights } from '@/routes/app/channels';
import { channelName, type SidebarChannel } from '@/types/app/channel';
import { isConnectionLost } from '@/types/social-account-status';

const props = defineProps<{
    channel: SidebarChannel;
    reorderable: boolean;
}>();

const emit = defineEmits<{
    handleKeydown: [event: KeyboardEvent];
    reconnect: [];
}>();

const channelActionClass =
    'top-1.5 rounded-lg text-sidebar-foreground hover:bg-sidebar-action-hover active:translate-y-[0.5px] transition-[opacity,background-color,color,border-color] duration-[200ms,150ms,150ms,150ms] ease-[ease-in-out,ease-out,ease-out,ease-out] [&>svg]:text-muted-foreground md:opacity-0 md:group-hover/channel:opacity-100 md:group-has-focus-visible/channel:opacity-100 motion-reduce:transition-none';
const channelCardItemClass =
    'flex min-h-8 items-center gap-2 rounded-md py-2 ps-2 pe-3 text-sm leading-4 font-medium outline-hidden transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:bg-accent [&>svg]:size-4 [&>svg]:shrink-0 [&>svg]:text-muted-foreground';

const { canManageAccounts, canCreatePost } = useWorkspaceAbilities();
const { urlIsActive } = useActiveUrl();
const { isActiveChannel } = useActiveChannel();
const { channelPublishUrl, isChannelPublishPage } = usePublishView();
const { state: sidebarState, isMobile: sidebarIsMobile } = useSidebar();

const isCollapsedRail = computed(
    () => sidebarState.value === 'collapsed' && !sidebarIsMobile.value,
);
const hoverCardOpen = computed((): false | undefined => {
    if (isCollapsedRail.value) {
        return undefined;
    }

    return false;
});

const isCurrent = computed(() => isActiveChannel(props.channel.id));
const hasScheduledPosts = computed(() => props.channel.scheduled_posts_count > 0);
const { openCountOf } = useInboxCounts();
const inboxEnabled = useFeatureFlag('inbox');

const showsInbox = computed((): boolean => {
    if (!inboxEnabled.value) {
        return false;
    }

    return props.channel.has_inbox;
});
const openInboxCount = computed((): number => openCountOf(props.channel.id));
const hasOpenInbox = computed(() => openInboxCount.value > 0);
const lostConnection = computed(() => isConnectionLost(props.channel.status));

const avatarStatus = computed((): SidebarChannel['status'] | null => {
    if (canManageAccounts.value) {
        return null;
    }

    return props.channel.status;
});

const showsLostHint = computed((): boolean => {
    if (canManageAccounts.value) {
        return false;
    }

    return lostConnection.value;
});

const showsReconnectDot = computed((): boolean => {
    if (!canManageAccounts.value) {
        return false;
    }

    return lostConnection.value;
});

type Translate = (key: string, replacements?: Record<string, string>) => string;

const handleLabel = (t: Translate): string =>
    t('channels.reorder.handle', { name: channelName(props.channel) });

const toggled = ref<boolean | null>(null);
const isExpanded = computed(() => toggled.value ?? isCurrent.value);

const toggle = (): void => {
    toggled.value = !isExpanded.value;
};

const forwardHandleKeydown = (event: KeyboardEvent): void => {
    emit('handleKeydown', event);
};

const reconnect = (): void => {
    emit('reconnect');
};

const composePost = (): void => {
    openPostComposer({ socialAccountIds: [props.channel.id] });
};
</script>

<template>
    <SidebarMenuItem class="group/channel">
        <button
            v-if="reorderable"
            type="button"
            class="absolute top-2 -start-3.5 z-10 flex h-5 w-3.5 cursor-grab items-center justify-center rounded-sm text-muted-foreground opacity-0 outline-hidden transition-opacity group-hover/channel:opacity-100 group-data-[collapsible=icon]:hidden focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-sidebar-ring active:cursor-grabbing max-md:hidden"
            :aria-label="handleLabel($t)"
            :title="handleLabel($t)"
            :data-channel-handle="`sidebar:${channel.id}`"
            :data-testid="`sidebar-channel-handle-${channel.id}`"
            @keydown="forwardHandleKeydown"
        >
            <IconGripVertical class="size-3.5" />
        </button>
        <HoverCard
            :open-delay="100"
            :close-delay="150"
            :open="hoverCardOpen"
        >
            <HoverCardTrigger as-child>
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrent"
                    class="h-9 gap-2 py-1 ps-2 pe-8 max-md:pe-16 group-hover/channel:pe-16 group-has-focus-visible/channel:pe-16 data-[active=true]:bg-transparent data-[active=true]:hover:bg-sidebar-accent [&:has(~[data-sidebar=group-action]:hover)]:bg-sidebar-accent group-data-[collapsible=icon]:overflow-visible group-data-[collapsible=icon]:p-0.5! group-data-[collapsible=icon]:data-[active=true]:bg-sidebar-accent"
                >
                    <Link
                        :href="channelPublishUrl(channel.id)"
                        :data-testid="`sidebar-channel-${channel.id}`"
                    >
                        <ChannelAvatar
                            :platform="channel.platform"
                            :src="channel.avatar_url"
                            :verified="channel.verified_badge"
                            :name="channelName(channel)"
                            :size="28"
                            ring="sidebar"
                            :reserve-space="!isCollapsedRail"
                            :status="avatarStatus"
                            :account-id="channel.id"
                        />
                        <span
                            class="truncate text-sm group-data-[collapsible=icon]:hidden"
                            :data-testid="`sidebar-channel-name-${channel.id}`"
                            >{{ channelName(channel) }}</span
                        >
                    </Link>
                </SidebarMenuButton>
            </HoverCardTrigger>
            <HoverCardContent
                side="right"
                align="start"
                :side-offset="10"
                class="w-auto min-w-[140px] rounded-xl border-0 px-2 py-3 shadow-md dark:border dark:border-border"
                :data-testid="`sidebar-channel-${channel.id}-card`"
            >
                <p
                    class="truncate px-2 py-1.5 text-xs text-muted-foreground"
                    :data-testid="`sidebar-channel-${channel.id}-card-name`"
                >
                    {{ channelName(channel) }}
                </p>
                <p
                    v-if="showsLostHint"
                    class="px-2 pb-1.5 text-xs text-destructive"
                >
                    {{ $t('channels.connection_lost_hint') }}
                </p>
                <Link
                    :href="channelPublishUrl(channel.id)"
                    :class="channelCardItemClass"
                    :data-testid="`sidebar-channel-${channel.id}-card-publish`"
                >
                    <IconCalendarEvent />
                    {{ $t('channels.publish') }}
                </Link>
                <Link
                    v-if="showsInbox"
                    :href="inbox.url(channel.id)"
                    :class="channelCardItemClass"
                    :data-testid="`sidebar-channel-${channel.id}-card-inbox`"
                >
                    <IconMessages />
                    {{ $t('sidebar.inbox') }}
                </Link>
                <Link
                    :href="insights.url(channel.id)"
                    :class="channelCardItemClass"
                    :data-testid="`sidebar-channel-${channel.id}-card-insights`"
                >
                    <IconTrendingUp />
                    {{ $t('channels.insights') }}
                </Link>
            </HoverCardContent>
        </HoverCard>
        <TooltipProvider
            v-if="showsReconnectDot"
            :delay-duration="200"
        >
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="absolute start-1.5 top-0.5 z-10 size-2 cursor-pointer rounded-full bg-destructive ring-2 ring-sidebar outline-hidden focus-visible:ring-sidebar-ring group-data-[collapsible=icon]:start-0 group-data-[collapsible=icon]:top-0"
                        :aria-label="$t('channels.reconnect')"
                        :data-testid="`sidebar-channel-${channel.id}-lost`"
                        @click="reconnect"
                    />
                </TooltipTrigger>
                <TooltipContent side="right">
                    {{ $t('channels.connection_lost_hint') }}
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>
        <SidebarMenuBadge
            :class="[
                'top-2 right-0 group-hover/channel:hidden group-has-focus-visible/channel:hidden max-md:hidden',
                { hidden: isExpanded },
            ]"
            :data-testid="`sidebar-channel-count-${channel.id}`"
        >
            {{ channel.scheduled_posts_count }}
        </SidebarMenuBadge>
        <SidebarGroupAction
            v-if="canCreatePost"
            :class="['right-[30px]', channelActionClass]"
            :title="$t('channels.new_post')"
            :data-testid="`sidebar-channel-${channel.id}-new-post`"
            @click="composePost"
        >
            <IconPlus />
        </SidebarGroupAction>

        <SidebarGroupAction
            :class="['right-0.5 aria-expanded:bg-transparent', channelActionClass]"
            :aria-label="
                $t('sidebar.channel_submenu', {
                    name: channelName(channel),
                })
            "
            :aria-expanded="isExpanded"
            :data-testid="`sidebar-channel-${channel.id}-toggle`"
            @click="toggle"
        >
            <IconChevronDown
                :class="[
                    'transition-transform duration-200 ease-[ease] motion-reduce:transition-none',
                    { 'rotate-180': isExpanded },
                ]"
            />
        </SidebarGroupAction>

        <div
            class="motion-collapse"
            :data-expanded="isExpanded"
            :data-testid="`sidebar-channel-${channel.id}-submenu`"
        >
            <div>
                <SidebarMenuSub>
                    <SidebarMenuSubItem>
                        <SidebarMenuSubButton
                            as-child
                            :is-active="isChannelPublishPage(channel.id)"
                        >
                            <Link
                                :href="channelPublishUrl(channel.id)"
                                :data-testid="`sidebar-channel-${channel.id}-publish`"
                            >
                                <IconCalendarEvent />
                                <span class="min-w-0 flex-1 truncate">{{ $t('channels.publish') }}</span>
                                <span
                                    v-if="hasScheduledPosts"
                                    class="flex w-6 shrink-0 justify-center tabular-nums"
                                    :data-testid="`sidebar-channel-${channel.id}-publish-count`"
                                >{{ channel.scheduled_posts_count }}</span>
                            </Link>
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                    <SidebarMenuSubItem v-if="showsInbox">
                        <SidebarMenuSubButton
                            as-child
                            :is-active="urlIsActive(inbox.url(channel.id))"
                        >
                            <Link
                                :href="inbox.url(channel.id)"
                                :data-testid="`sidebar-channel-${channel.id}-inbox`"
                            >
                                <IconMessages />
                                <span class="min-w-0 flex-1 truncate">{{ $t('sidebar.inbox') }}</span>
                                <span
                                    v-if="hasOpenInbox"
                                    class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary-subtle px-1.5 text-xs font-medium text-primary-text tabular-nums"
                                    :data-testid="`sidebar-channel-${channel.id}-inbox-count`"
                                >{{ openInboxCount }}</span>
                            </Link>
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                    <SidebarMenuSubItem>
                        <SidebarMenuSubButton
                            as-child
                            :is-active="urlIsActive(insights.url(channel.id))"
                        >
                            <Link
                                :href="insights.url(channel.id)"
                                :data-testid="`sidebar-channel-${channel.id}-insights`"
                            >
                                <IconTrendingUp />
                                <span>{{ $t('channels.insights') }}</span>
                            </Link>
                        </SidebarMenuSubButton>
                    </SidebarMenuSubItem>
                </SidebarMenuSub>
            </div>
        </div>
    </SidebarMenuItem>
</template>
