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

import AdminDetailList from '@/components/admin/shared/AdminDetailList.vue';
import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import StripeCustomerLink from '@/components/admin/shared/StripeCustomerLink.vue';
import SessionDevice from '@/components/admin/users/profile/SessionDevice.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import date from '@/date';
import { humanize, orDash } from '@/lib/admin/format';
import { blank, filled, transform } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import type { Language, SharedData } from '@/types';
import type { AdminDetailRow } from '@/types/admin/shared';
import type { AdminUserOverview } from '@/types/admin/users';

const props = defineProps<{
    data: AdminUserOverview;
}>();

const hasSignInMethod = computed((): boolean => {
    if (props.data.sign_in.password) {
        return true;
    }

    if (props.data.sign_in.google) {
        return true;
    }

    return props.data.sign_in.github;
});

const hasLastSession = computed(() => filled(props.data.last_seen.user_agent));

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

const preferences: AdminDetailRow[] = [
    { key: 'locale', label: 'Language' },
    { key: 'timezone', label: 'Time zone' },
    { key: 'theme', label: 'Theme' },
    { key: 'time-format', label: 'Time format' },
    { key: 'week', label: 'Week starts on' },
    { key: 'post-action', label: 'Default posting action' },
];

const page = usePage<SharedData>();

const language = computed((): Language | undefined => {
    const languages = page.props.languages;

    if (filled(languages)) {
        return languages.find((option) => option.code === props.data.preferences.locale);
    }

    return undefined;
});

const THEME_ICONS: Record<string, Component> = {
    light: IconSun,
    dark: IconMoon,
    system: IconDeviceDesktop,
};

const themeIcon = (theme: string | null): Component => {
    const icon = transform(theme, (value) => THEME_ICONS[value]);

    if (filled(icon)) {
        return icon;
    }

    return IconDeviceDesktop;
};

const preferenceIcons = computed((): { key: string; icon: Component; value: string }[] => [
    { key: 'timezone', icon: IconWorld, value: orDash(props.data.preferences.timezone) },
    { key: 'theme', icon: themeIcon(props.data.preferences.theme), value: humanize(props.data.preferences.theme) },
    { key: 'time-format', icon: IconClock, value: orDash(props.data.preferences.time_format) },
    { key: 'week', icon: IconCalendarWeek, value: humanize(props.data.preferences.week_starts_on) },
    { key: 'post-action', icon: IconSend, value: humanize(props.data.preferences.default_post_action) },
]);

const attribution = computed((): AdminDetailRow[] =>
    Object.entries(props.data.attribution).map(([key, value]) => ({
        key,
        label: key,
        value,
    })),
);

const hasAttribution = computed(() => filled(attribution.value));
</script>

<template>
    <div class="flex flex-col gap-10" data-testid="admin-user-overview">
        <SettingsSection title="Account">
            <AdminDetailList :rows="account">
                <template #row-sign-in>
                    <span
                        class="flex flex-wrap items-center justify-end gap-3"
                        data-testid="admin-user-sign-in"
                    >
                        <span
                            v-if="data.sign_in.password"
                            class="inline-flex items-center gap-1.5"
                            data-testid="admin-user-sign-in-password"
                        >
                            <IconMail class="size-4 text-muted-foreground" />
                            Email
                        </span>
                        <span
                            v-if="data.sign_in.google"
                            class="inline-flex items-center gap-1.5"
                            data-testid="admin-user-sign-in-google"
                        >
                            <Google aria-hidden="true" class="size-4 shrink-0" />
                            Google
                        </span>
                        <span
                            v-if="data.sign_in.github"
                            class="inline-flex items-center gap-1.5"
                            data-testid="admin-user-sign-in-github"
                        >
                            <Github
                                aria-hidden="true"
                                class="size-4 shrink-0 text-foreground [&_path]:fill-current"
                            />
                            GitHub
                        </span>
                        <span v-if="!hasSignInMethod">{{ MISSING_VALUE }}</span>
                    </span>
                </template>
                <template #row-device>
                    <SessionDevice
                        v-if="hasLastSession"
                        :user-agent="data.last_seen.user_agent"
                        data-testid="admin-user-last-device"
                    />
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
                <template #row-stripe>
                    <StripeCustomerLink v-if="data.links.stripe" :url="data.links.stripe" />
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
            </AdminDetailList>
        </SettingsSection>

        <SettingsSection title="Lifecycle">
            <AdminDetailList :rows="lifecycle" />
        </SettingsSection>

        <SettingsSection
            title="Welcome answers"
            description="What they told us when they signed up."
        >
            <AdminDetailList :rows="welcome" />
        </SettingsSection>

        <SettingsSection
            title="Attribution"
            description="Where the signup came from (UTM and ad click ids)."
        >
            <AdminDetailList v-if="hasAttribution" :rows="attribution" />
            <AdminEmptyState v-else>No attribution recorded.</AdminEmptyState>
        </SettingsSection>

        <SettingsSection title="Preferences">
            <AdminDetailList :rows="preferences">
                <template #row-locale>
                    <span
                        v-if="language"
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
                <template v-for="row in preferenceIcons" :key="row.key" #[`row-${row.key}`]>
                    <span class="inline-flex items-center gap-1.5">
                        <component :is="row.icon" class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ row.value }}
                    </span>
                </template>
            </AdminDetailList>
        </SettingsSection>
    </div>
</template>
