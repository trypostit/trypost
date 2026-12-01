<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    IconCalendarWeek,
    IconClock,
    IconDeviceDesktop,
    IconMail,
    IconMoon,
    IconSend,
    IconSun,
    IconWorld,
} from '@tabler/icons-vue';
import Github from '@thesvg/vue/github';
import Google from '@thesvg/vue/google';
import { computed, type Component } from 'vue';

import DetailList from '@/components/admin/shared/DetailList.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StripeCustomerLink from '@/components/admin/users/profile/StripeCustomerLink.vue';
import UserHealth from '@/components/admin/users/profile/UserHealth.vue';
import SessionDevice from '@/components/settings/SessionDevice.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import date from '@/date';
import { humanize, orDash } from '@/lib/admin/format';
import { blank, filled } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import type { Theme } from '@/preferences';
import type { Language, SharedData } from '@/types';
import type { AdminDetailRow } from '@/types/admin/shared';
import type { AdminUserOverview, SignInMethod } from '@/types/admin/users';

const props = defineProps<{
    data: AdminUserOverview;
}>();

const SIGN_IN_METHODS: Record<SignInMethod, { label: string; icon: Component; iconClass?: string }> = {
    google: { label: 'Google', icon: Google },
    github: { label: 'GitHub', icon: Github, iconClass: 'text-foreground [&_path]:fill-current' },
    email: { label: 'Email', icon: IconMail, iconClass: 'text-muted-foreground' },
};

const account = computed((): AdminDetailRow[] => [
    { key: 'sign-in', label: 'Signs in with' },
    { key: 'verified', label: 'Email verified', value: date.formatDateTime(props.data.sign_in.email_verified_at) },
    { key: 'signup', label: 'Signed up', value: date.formatDateTime(props.data.signup.at) },
    { key: 'signup-ip', label: 'Signup IP', value: orDash(props.data.signup.ip) },
    { key: 'last-seen', label: 'Last seen', value: date.formatDateTime(props.data.last_seen.at) },
    { key: 'last-ip', label: 'Last IP', value: orDash(props.data.last_seen.ip) },
    { key: 'device', label: 'Last device' },
    { key: 'stripe', label: 'Stripe customer' },
]);

const lifecycle = computed((): AdminDetailRow[] => [
    { key: 'stage', label: 'Lifecycle stage', value: humanize(props.data.lifecycle.stage) },
    { key: 'activated', label: 'Activated', value: date.formatDateTime(props.data.lifecycle.activated_at) },
    { key: 'first-paid', label: 'First paid', value: date.formatDateTime(props.data.lifecycle.first_paid_at) },
    { key: 'onboarding', label: 'Finished onboarding', value: date.formatDateTime(props.data.lifecycle.onboarding_completed_at) },
]);

const welcome = computed((): AdminDetailRow[] => [
    { key: 'persona', label: 'Persona', value: humanize(props.data.welcome.persona) },
    { key: 'goals', label: 'Goals', value: goalsLabel.value },
    { key: 'software', label: 'Used before', value: orDash(props.data.welcome.previous_software) },
    { key: 'referral', label: 'Found us through', value: humanize(props.data.welcome.referral_source) },
]);

const goalsLabel = computed((): string => {
    if (blank(props.data.welcome.goals)) {
        return MISSING_VALUE;
    }

    return props.data.welcome.goals.map(humanize).join(', ');
});

const page = usePage<SharedData>();

const language = computed((): Language | undefined => {
    const languages = page.props.languages;

    if (filled(languages)) {
        return languages.find((option) => option.code === props.data.preferences.locale);
    }

    return undefined;
});

const THEME_ICONS: Record<Theme, Component> = {
    light: IconSun,
    dark: IconMoon,
    system: IconDeviceDesktop,
};

const themeIcon = (theme: Theme | null): Component => {
    if (filled(theme)) {
        return THEME_ICONS[theme];
    }

    return IconDeviceDesktop;
};

const preferenceRows = computed((): (AdminDetailRow & { icon: Component; value: string })[] => [
    { key: 'timezone', label: 'Time zone', icon: IconWorld, value: orDash(props.data.preferences.timezone) },
    { key: 'theme', label: 'Theme', icon: themeIcon(props.data.preferences.theme), value: humanize(props.data.preferences.theme) },
    { key: 'time-format', label: 'Time format', icon: IconClock, value: orDash(props.data.preferences.time_format) },
    { key: 'week', label: 'Week starts on', icon: IconCalendarWeek, value: humanize(props.data.preferences.week_starts_on) },
    { key: 'post-action', label: 'Default posting action', icon: IconSend, value: humanize(props.data.preferences.default_post_action) },
]);

const preferences = computed((): AdminDetailRow[] => [{ key: 'locale', label: 'Language' }, ...preferenceRows.value]);

const attribution = computed((): AdminDetailRow[] =>
    Object.entries(props.data.attribution).map(([key, value]) => ({
        key,
        label: key,
        value,
    })),
);

</script>

<template>
    <div class="flex flex-col gap-10" data-testid="admin-user-overview">
        <UserHealth v-if="filled(data.health)" :health="data.health" />

        <SettingsSection title="Account">
            <DetailList :rows="account">
                <template #row-sign-in>
                    <span
                        class="flex flex-wrap items-center justify-end gap-3"
                        data-testid="admin-user-sign-in"
                    >
                        <span
                            v-for="method in data.sign_in.methods"
                            :key="method"
                            class="inline-flex items-center gap-1.5"
                            :data-testid="`admin-user-sign-in-${method}`"
                        >
                            <component
                                :is="SIGN_IN_METHODS[method].icon"
                                aria-hidden="true"
                                class="size-4 shrink-0"
                                :class="SIGN_IN_METHODS[method].iconClass"
                            />
                            {{ SIGN_IN_METHODS[method].label }}
                        </span>
                        <span v-if="blank(data.sign_in.methods)">{{ MISSING_VALUE }}</span>
                    </span>
                </template>
                <template #row-device>
                    <SessionDevice
                        v-if="filled(data.last_seen.user_agent)"
                        :user-agent="data.last_seen.user_agent"
                        data-testid="admin-user-last-device"
                    />
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
                <template #row-stripe>
                    <StripeCustomerLink v-if="filled(data.links.stripe_id)" :customer-id="data.links.stripe_id" />
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
            </DetailList>
        </SettingsSection>

        <SettingsSection title="Lifecycle">
            <DetailList :rows="lifecycle" />
        </SettingsSection>

        <SettingsSection
            title="Welcome answers"
            description="What they told us when they signed up."
        >
            <DetailList :rows="welcome" />
        </SettingsSection>

        <SettingsSection
            title="Attribution"
            description="Where the signup came from (UTM and ad click ids)."
        >
            <DetailList v-if="filled(attribution)" :rows="attribution" />
            <EmptyMessage v-else>No attribution recorded.</EmptyMessage>
        </SettingsSection>

        <SettingsSection title="Preferences">
            <DetailList :rows="preferences">
                <template #row-locale>
                    <span
                        v-if="filled(language)"
                        class="inline-flex items-center gap-1.5"
                        data-testid="admin-user-language"
                    >
                        <img
                            :src="language.flag"
                            alt=""
                            class="size-4 shrink-0 rounded-full object-cover"
                        />
                        {{ language.name }}
                    </span>
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
                <template v-for="row in preferenceRows" :key="row.key" #[`row-${row.key}`]>
                    <span class="inline-flex items-center gap-1.5">
                        <component :is="row.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ row.value }}
                    </span>
                </template>
            </DetailList>
        </SettingsSection>
    </div>
</template>
