<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import ProfileController from '@/actions/App/Http/Controllers/App/Settings/ProfileController';
import DeleteUser from '@/components/app/DeleteUser.vue';
import PhotoUpload from '@/components/app/PhotoUpload.vue';
import ProfileLoginSettings from '@/components/app/settings/profile/ProfileLoginSettings.vue';
import ProfileSessions from '@/components/app/settings/profile/ProfileSessions.vue';
import SettingsField from '@/components/app/settings/SettingsField.vue';
import PageTabs from '@/components/PageTabs.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Separator } from '@/components/ui/separator';
import { TabsContent } from '@/components/ui/tabs';
import { deletePhoto, uploadPhoto } from '@/routes/app/profile';
import { send } from '@/routes/verification';
import type { ProfileSettings } from '@/types/app/profile-settings';

type ProfileTab = 'profile' | 'login' | 'sessions';

const PROFILE_TABS: ProfileTab[] = ['profile', 'login', 'sessions'];

defineProps<ProfileSettings>();

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <PageTabs
        :model-value="tab"
        :tabs="PROFILE_TABS"
        test-id-prefix="profile-tab"
        class="flex flex-col gap-8"
        keeps-tab-in-url
    >
        <template #label="{ tab }">{{ $t(`settings.profile.tabs.${tab}`) }}</template>

        <TabsContent value="profile" class="flex flex-col gap-10">
            <SettingsSection
                :title="$t('settings.profile.photo_heading')"
                :description="$t('settings.profile.photo_description')"
            >
                <PhotoUpload
                    :photo-url="user.photo_url"
                    :has-photo="user.has_photo"
                    :name="user.name"
                    :upload-url="uploadPhoto().url"
                    :delete-url="deletePhoto().url"
                    size="sm"
                />
            </SettingsSection>

            <Separator />

            <SettingsSection
                :title="$t('settings.profile.heading')"
                :description="$t('settings.profile.description')"
            >
                <Form
                    v-bind="ProfileController.update.form()"
                    class="flex flex-col gap-6"
                    v-slot="{ errors, processing }"
                >
                    <SettingsField
                        :label="$t('settings.profile.name')"
                        for="name"
                        :error="errors.name"
                    >
                        <Input
                            id="name"
                            name="name"
                            :default-value="user.name"
                            autocomplete="name"
                            :placeholder="$t('settings.profile.name_placeholder')"
                        />
                    </SettingsField>

                    <SettingsField
                        :label="$t('settings.profile.email')"
                        for="email"
                        :error="errors.email"
                    >
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            :default-value="user.email"
                            autocomplete="username"
                            :placeholder="$t('settings.profile.email_placeholder')"
                        />
                    </SettingsField>

                    <div
                        v-if="mustVerifyEmail && !user.email_verified_at"
                        class="-mt-4 flex flex-col gap-2"
                    >
                        <p class="text-sm text-muted-foreground">
                            {{ $t('settings.profile.email_unverified') }}
                            <Link
                                :href="send()"
                                as="button"
                                class="cursor-pointer text-primary-text underline underline-offset-4 transition-control hover:text-primary-text-hover"
                            >
                                {{ $t('settings.profile.resend_verification') }}
                            </Link>
                        </p>
                    </div>

                    <Button
                        :disabled="processing"
                        class="self-start"
                        data-testid="update-profile-button"
                    >
                        {{ $t('settings.profile.save') }}
                    </Button>
                </Form>
            </SettingsSection>

            <template v-if="!page.props.impersonating">
                <Separator />

                <DeleteUser
                    :has-password="hasPassword"
                    :balance-lost-with-account="balanceLostWithAccount"
                />
            </template>
        </TabsContent>

        <TabsContent value="login">
            <ProfileLoginSettings
                :has-password="hasPassword"
                :password-requirements="passwordRequirements"
                :connected-accounts="connectedAccounts"
            />
        </TabsContent>

        <TabsContent value="sessions">
            <ProfileSessions :sessions="sessions" />
        </TabsContent>
    </PageTabs>
</template>
