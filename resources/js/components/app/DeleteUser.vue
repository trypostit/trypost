<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { IconAlertTriangle } from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, useTemplateRef } from 'vue';

import ProfileController from '@/actions/App/Http/Controllers/App/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { clearSession } from '@/lib/app/clearSession';
import { blank, filled } from '@/lib/helpers';

const props = defineProps<{
    hasPassword: boolean;
    balanceLostWithAccount: string | null;
}>();

const page = usePage();
const userEmail = computed(() => page.props.auth.user.email);

const userId = page.props.auth.user.id;

/** A deletion Stripe refuses also lands here as a success, with the user still signed in. */
const clearDeletedSession = (): void => {
    if (blank(page.props.auth.user)) {
        clearSession(userId);
    }
};

const passwordInput = useTemplateRef('passwordInput');
const emailInput = useTemplateRef('emailInput');

const focusFirstInput = () => {
    if (props.hasPassword) {
        passwordInput.value?.$el?.focus();
    } else {
        emailInput.value?.$el?.focus();
    }
};
</script>

<template>
    <SettingsSection
        :title="$t('settings.delete_account.heading')"
        :description="$t('settings.delete_account.description')"
    >
        <div
            class="flex items-start gap-3 rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-foreground"
            data-testid="delete-account-warning"
        >
            <IconAlertTriangle
                class="mt-0.5 size-4 shrink-0 text-destructive"
            />
            <div class="grid gap-0.5">
                <p class="font-emphasis">
                    {{ $t('settings.delete_account.warning') }}
                </p>
                <p class="text-muted-foreground">
                    {{ $t('settings.delete_account.warning_message') }}
                </p>
            </div>
        </div>

        <Dialog>
            <DialogTrigger as-child>
                <Button
                    variant="destructive"
                    class="self-start"
                    data-testid="delete-account-button"
                >
                    {{ $t('settings.delete_account.button') }}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <Form
                    v-bind="ProfileController.destroy.form()"
                    reset-on-success
                    @success="clearDeletedSession"
                    @error="focusFirstInput"
                    :options="{
                        preserveScroll: true,
                    }"
                    class="space-y-6"
                    v-slot="{ errors, processing, reset, clearErrors }"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            $t('settings.delete_account.modal_title')
                        }}</DialogTitle>
                        <DialogDescription>
                            {{
                                hasPassword
                                    ? $t(
                                          'settings.delete_account.modal_description_password',
                                      )
                                    : trans(
                                          'settings.delete_account.modal_description_email',
                                          { email: userEmail },
                                      )
                            }}
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        v-if="filled(balanceLostWithAccount)"
                        class="flex items-start gap-3 rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-foreground"
                        data-testid="delete-account-balance-warning"
                    >
                        <IconAlertTriangle
                            class="mt-0.5 size-4 shrink-0 text-destructive"
                        />
                        <p>
                            {{
                                $t('settings.delete_account.balance_warning', {
                                    balance: balanceLostWithAccount,
                                })
                            }}
                        </p>
                    </div>

                    <div v-if="hasPassword" class="grid gap-2">
                        <Label for="password" class="sr-only">
                            {{ $t('settings.delete_account.password') }}
                        </Label>
                        <Input
                            id="password"
                            data-testid="delete-account-password"
                            type="password"
                            name="password"
                            ref="passwordInput"
                            :placeholder="
                                trans(
                                    'settings.delete_account.password_placeholder',
                                )
                            "
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <div v-else class="grid gap-2">
                        <Label for="email_confirmation" class="sr-only">{{
                            $t('settings.profile.email')
                        }}</Label>
                        <Input
                            id="email_confirmation"
                            type="email"
                            name="email_confirmation"
                            ref="emailInput"
                            :placeholder="
                                trans(
                                    'settings.delete_account.email_placeholder',
                                )
                            "
                            autocomplete="off"
                        />
                        <InputError :message="errors.email_confirmation" />
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button
                                variant="ghost"
                                @click="
                                    () => {
                                        clearErrors();
                                        reset();
                                    }
                                "
                            >
                                {{ $t('settings.delete_account.cancel') }}
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            :loading="processing"
                            data-testid="delete-account-confirm"
                        >
                            {{ $t('settings.delete_account.confirm') }}
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </SettingsSection>
</template>
