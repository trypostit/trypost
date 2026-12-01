<script setup lang="ts">
import { computed, useTemplateRef } from 'vue';

import SessionController from '@/actions/App/Http/Controllers/App/Settings/SessionController';
import ConfirmDeleteModal from '@/components/app/ConfirmDeleteModal.vue';
import SessionRow from '@/components/settings/SessionRow.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import date from '@/date';
import type { ActiveSession } from '@/types/session';

type Translate = (key: string, replacements?: Record<string, string>) => string;

const props = defineProps<{
    sessions: ActiveSession[];
}>();

const orderedSessions = computed<ActiveSession[]>(() => [
    ...props.sessions.filter((session) => session.is_current),
    ...props.sessions.filter((session) => !session.is_current),
]);

const lastActivity = (translate: Translate, session: ActiveSession): string =>
    translate('settings.profile.sessions.last_activity', {
        time: date.diffForHumans(session.last_active),
    });

const logoutDialog = useTemplateRef('logoutDialog');

const openLogoutDialog = (): void => {
    logoutDialog.value?.open({ url: SessionController.destroyOthers.url() });
};
</script>

<template>
    <SettingsSection
        data-testid="profile-sessions"
        :title="$t('settings.profile.sessions.title')"
        :description="$t('settings.profile.sessions.description')"
    >
        <template #actions>
            <Button
                variant="outline"
                data-test="log-out-other-sessions-button"
                :disabled="sessions.length <= 1"
                @click="openLogoutDialog"
            >
                {{ $t('settings.profile.sessions.log_out_others') }}
            </Button>
        </template>

        <ul class="flex flex-col gap-2">
            <SessionRow
                v-for="session in orderedSessions"
                :key="session.id"
                :session="session"
                data-test="session-row"
            >
                <p
                    v-if="!session.is_current"
                    class="-mt-0.5 text-xs leading-4 text-muted-foreground"
                    :data-testid="`session-last-activity-${session.id}`"
                >
                    {{ lastActivity($t, session) }}
                </p>
                <template #actions>
                    <Badge
                        v-if="session.is_current"
                        variant="success"
                        class="shrink-0"
                    >
                        {{ $t('settings.profile.sessions.active_now') }}
                    </Badge>
                </template>
            </SessionRow>
        </ul>

        <ConfirmDeleteModal
            ref="logoutDialog"
            :title="$t('settings.profile.sessions.modal_title')"
            :description="$t('settings.profile.sessions.modal_description')"
            :action="$t('settings.profile.sessions.submit')"
            :cancel="$t('settings.profile.sessions.cancel')"
            action-test-id="confirm-log-out-other-sessions"
        />
    </SettingsSection>
</template>
