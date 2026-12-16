<script setup lang="ts">
import SessionDevice from '@/components/settings/SessionDevice.vue';
import SettingsListRow from '@/components/settings/SettingsListRow.vue';
import { browserIconUrl, parseBrowserName } from '@/lib/userAgent';
import type { ActiveSession } from '@/types/session';

defineProps<{
    session: ActiveSession;
}>();
</script>

<template>
    <SettingsListRow>
        <template #media>
            <img
                :src="browserIconUrl(session.user_agent)"
                :alt="parseBrowserName(session.user_agent)"
                class="size-9 shrink-0 object-contain"
                :data-testid="`session-browser-icon-${session.id}`"
            />
        </template>
        <SessionDevice
            :user-agent="session.user_agent"
            :show-browser-icon="false"
            :os-icon-test-id="`session-os-icon-${session.id}`"
        />
        <slot />
        <template #actions>
            <slot name="actions" />
        </template>
    </SettingsListRow>
</template>
