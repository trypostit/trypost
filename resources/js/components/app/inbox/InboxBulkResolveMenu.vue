<script setup lang="ts">
import { IconCircleCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInboxResolutions } from '@/composables/app/inbox/useInboxResolutions';
import { filled } from '@/lib/helpers';
import { InboxResolveScope, InboxTab } from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        channelIds: string[];
        conversationId: string | null;
        tab?: InboxTab;
    }>(),
    { tab: InboxTab.Comments },
);

const { resolveMany } = useInboxResolutions();

const isMentions = computed(() => props.tab === InboxTab.Mentions);

interface ResolveMenuKeys {
    label: string;
    all: string;
    older: string;
    conversation: string;
}

const RESOLVE_MENU_KEYS: Record<InboxTab, ResolveMenuKeys> = {
    [InboxTab.Comments]: {
        label: 'inbox.resolve_menu.label',
        all: 'inbox.resolve_menu.all',
        older: 'inbox.resolve_menu.older',
        conversation: 'inbox.resolve_menu.conversation',
    },
    [InboxTab.Mentions]: {
        label: 'inbox.resolve_menu.mentions_label',
        all: 'inbox.resolve_menu.mentions_all',
        older: 'inbox.resolve_menu.mentions_older',
        conversation: 'inbox.resolve_menu.conversation',
    },
    [InboxTab.Messages]: {
        label: 'inbox.resolve_menu.messages_label',
        all: 'inbox.resolve_menu.messages_all',
        older: 'inbox.resolve_menu.messages_older',
        conversation: 'inbox.resolve_menu.messages_conversation',
    },
};

const menuKeys = computed(() => RESOLVE_MENU_KEYS[props.tab]);

const canResolveConversation = computed((): boolean => {
    if (isMentions.value) {
        return false;
    }

    return filled(props.conversationId);
});

const resolveAll = (): void => {
    resolveMany(InboxResolveScope.All, {
        channelIds: props.channelIds,
        tab: props.tab,
    });
};

const resolveOlder = (): void => {
    resolveMany(InboxResolveScope.Older, {
        channelIds: props.channelIds,
        tab: props.tab,
    });
};

const resolveConversation = (): void => {
    if (filled(props.conversationId)) {
        resolveMany(InboxResolveScope.Conversation, {
            conversationId: props.conversationId,
        });
    }
};
</script>

<template>
    <InboxTooltip :label="$t(menuKeys.label)" wraps-trigger>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="shrink-0 data-[state=open]:bg-accent"
                    :aria-label="$t(menuKeys.label)"
                    data-testid="inbox-bulk-resolve"
                >
                    <IconCircleCheck class="size-4 text-muted-foreground" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem
                    data-testid="inbox-resolve-all"
                    @select="resolveAll"
                >
                    {{ $t(menuKeys.all) }}
                </DropdownMenuItem>
                <DropdownMenuItem
                    data-testid="inbox-resolve-older"
                    @select="resolveOlder"
                >
                    {{ $t(menuKeys.older) }}
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="canResolveConversation"
                    data-testid="inbox-resolve-conversation"
                    @select="resolveConversation"
                >
                    {{ $t(menuKeys.conversation) }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </InboxTooltip>
</template>
