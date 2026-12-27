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
import type { InboxTab } from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        channelIds: string[];
        conversationId: string | null;
        tab?: InboxTab;
    }>(),
    { tab: 'comments' },
);

const { resolveMany } = useInboxResolutions();

const isMentions = computed(() => props.tab === 'mentions');

const LABEL_KEYS: Record<InboxTab, string> = {
    comments: 'label',
    mentions: 'mentions_label',
    messages: 'messages_label',
};
const ALL_KEYS: Record<InboxTab, string> = {
    comments: 'all',
    mentions: 'mentions_all',
    messages: 'messages_all',
};
const OLDER_KEYS: Record<InboxTab, string> = {
    comments: 'older',
    mentions: 'mentions_older',
    messages: 'messages_older',
};

const labelKey = computed(() => LABEL_KEYS[props.tab]);

const allKey = computed(() => ALL_KEYS[props.tab]);

const olderKey = computed(() => OLDER_KEYS[props.tab]);

const conversationKey = computed((): string => {
    if (props.tab === 'messages') {
        return 'messages_conversation';
    }

    return 'conversation';
});

const canResolveConversation = computed((): boolean => {
    if (isMentions.value) {
        return false;
    }

    return filled(props.conversationId);
});

const resolveAll = (): void => {
    resolveMany('all', { channelIds: props.channelIds, tab: props.tab });
};

const resolveOlder = (): void => {
    resolveMany('older', { channelIds: props.channelIds, tab: props.tab });
};

const resolveConversation = (): void => {
    if (props.conversationId) {
        resolveMany('conversation', { conversationId: props.conversationId });
    }
};
</script>

<template>
    <InboxTooltip :label="$t(`inbox.resolve_menu.${labelKey}`)" wraps-trigger>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="shrink-0 data-[state=open]:bg-accent"
                    :aria-label="$t(`inbox.resolve_menu.${labelKey}`)"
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
                    {{ $t(`inbox.resolve_menu.${allKey}`) }}
                </DropdownMenuItem>
                <DropdownMenuItem
                    data-testid="inbox-resolve-older"
                    @select="resolveOlder"
                >
                    {{ $t(`inbox.resolve_menu.${olderKey}`) }}
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="canResolveConversation"
                    data-testid="inbox-resolve-conversation"
                    @select="resolveConversation"
                >
                    {{ $t(`inbox.resolve_menu.${conversationKey}`) }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </InboxTooltip>
</template>
