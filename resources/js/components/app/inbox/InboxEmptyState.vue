<script setup lang="ts">
import { IconMessages, IconPlus } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxListeningIllustration from '@/components/app/inbox/InboxListeningIllustration.vue';
import { Button } from '@/components/ui/button';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { InboxTab } from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        filtered: boolean;
        tab?: InboxTab;
        resettable?: boolean;
    }>(),
    { tab: InboxTab.Comments, resettable: false },
);

const emit = defineEmits<{
    reset: [];
}>();

const resetFilters = (): void => {
    emit('reset');
};

const { canManageAccounts } = useWorkspaceAbilities();
const { open: openConnectDialog } = useConnectChannelDialog();

const FILTERED_TITLE_KEYS: Record<InboxTab, string> = {
    [InboxTab.Comments]: 'inbox.empty.filtered_title',
    [InboxTab.Mentions]: 'inbox.mentions.filtered_title',
    [InboxTab.Messages]: 'inbox.direct_messages.filtered_title',
};

const TITLE_KEYS: Record<InboxTab, string> = {
    [InboxTab.Comments]: 'inbox.empty.title',
    [InboxTab.Mentions]: 'inbox.empty.mentions_title',
    [InboxTab.Messages]: 'inbox.empty.messages_title',
};

const DESCRIPTION_KEYS: Record<InboxTab, string> = {
    [InboxTab.Comments]: 'inbox.empty.description',
    [InboxTab.Mentions]: 'inbox.empty.mentions_description',
    [InboxTab.Messages]: 'inbox.empty.messages_description',
};

const MEMBER_DESCRIPTION_KEYS: Record<InboxTab, string> = {
    [InboxTab.Comments]: 'inbox.empty.member_description',
    [InboxTab.Mentions]: 'inbox.empty.mentions_member_description',
    [InboxTab.Messages]: 'inbox.empty.messages_member_description',
};

const filteredTitleKey = computed((): string => FILTERED_TITLE_KEYS[props.tab]);

const titleKey = computed((): string => TITLE_KEYS[props.tab]);

const descriptionKey = computed((): string => {
    if (canManageAccounts.value) {
        return DESCRIPTION_KEYS[props.tab];
    }

    return MEMBER_DESCRIPTION_KEYS[props.tab];
});

const connectChannel = (): void => {
    openConnectDialog();
};
</script>

<template>
    <EmptyState
        v-if="filtered"
        :icon="IconMessages"
        :title="$t(filteredTitleKey)"
        :description="$t('inbox.empty.filtered_description')"
        data-testid="inbox-empty-filtered"
    >
        <template v-if="resettable" #action>
            <Button
                variant="outline"
                data-testid="inbox-empty-reset"
                @click="resetFilters"
            >
                {{ $t('inbox.filters.reset') }}
            </Button>
        </template>
    </EmptyState>
    <EmptyState
        v-else
        :title="$t(titleKey)"
        :description="$t(descriptionKey)"
        description-class="min-h-16"
        data-testid="inbox-empty"
    >
        <template #illustration>
            <InboxListeningIllustration :tab="tab" />
        </template>
        <template v-if="canManageAccounts" #action>
            <Button data-testid="inbox-empty-connect" @click="connectChannel">
                <IconPlus aria-hidden="true" />
                {{ $t('inbox.empty.connect') }}
            </Button>
        </template>
    </EmptyState>
</template>
