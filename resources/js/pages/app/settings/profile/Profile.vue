<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { reactiveOmit } from '@vueuse/core';

import ProfileTabs from '@/components/app/settings/profile/ProfileTabs.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import WelcomeLayout from '@/layouts/WelcomeLayout.vue';
import { index as postsIndex } from '@/routes/app/posts';
import type { ProfileSettings } from '@/types/app/profile-settings';

const props = defineProps<ProfileSettings & { hasAppAccess: boolean }>();

const settings = reactiveOmit(props, 'hasAppAccess');
</script>

<template>
    <Head :title="$t('settings.profile.title')" />

    <SettingsLayout v-if="hasAppAccess" :title="$t('settings.profile.title')">
        <ProfileTabs v-bind="settings" />
    </SettingsLayout>

    <WelcomeLayout v-else :back-url="postsIndex.url()" align-top>
        <div class="mx-auto flex w-full max-w-[600px] flex-col gap-8 md:pt-10">
            <HeaderTitle :title="$t('settings.profile.title')" />
            <ProfileTabs v-bind="settings" />
        </div>
    </WelcomeLayout>
</template>
