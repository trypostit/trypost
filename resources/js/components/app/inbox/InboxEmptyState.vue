<script setup lang="ts">
import { IconMessages, IconPlus } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxEmptyIllustration from '@/components/app/inbox/InboxEmptyIllustration.vue';
import { Button } from '@/components/ui/button';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import type { InboxTab } from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        filtered: boolean;
        tab?: InboxTab;
        resettable?: boolean;
    }>(),
    { tab: 'comments', resettable: false },
);

const emit = defineEmits<{
    reset: [];
}>();

const resetFilters = (): void => {
    emit('reset');
};

const { canManageAccounts } = useWorkspaceAbilities();
const { open: openConnectDialog } = useConnectChannelDialog();

const filteredTitleKey = computed((): string => {
    if (props.tab === 'messages') {
        return 'inbox.direct_messages.filtered_title';
    }

    if (props.tab === 'mentions') {
        return 'inbox.mentions.filtered_title';
    }

    return 'inbox.empty.filtered_title';
});

const descriptionKey = computed((): string => {
    if (canManageAccounts.value) {
        return 'inbox.empty.description';
    }

    return 'inbox.empty.member_description';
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
        :title="$t('inbox.empty.title')"
        :description="$t(descriptionKey)"
        data-testid="inbox-empty"
    >
        <template #illustration>
            <InboxEmptyIllustration />
        </template>
        <template v-if="canManageAccounts" #action>
            <Button data-testid="inbox-empty-connect" @click="connectChannel">
                <IconPlus aria-hidden="true" />
                {{ $t('inbox.empty.connect') }}
            </Button>
        </template>
    </EmptyState>
</template>
