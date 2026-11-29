<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import TextLink from '@/components/app/TextLink.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login } from '@/routes';
</script>

<template>
    <AuthLayout
        :title="$t('auth.blocked_title')"
        :description="$t('auth.blocked_help')"
    >
        <Head :title="$t('auth.blocked_title')" />

        <div class="flex flex-col items-center gap-4">
            <Button as-child class="w-full">
                <a
                    href="mailto:support@trypost.it"
                    data-testid="blocked-contact-support"
                >
                    {{ $t('auth.blocked_contact') }}
                </a>
            </Button>

            <TextLink
                :href="login()"
                class="text-sm"
                data-testid="blocked-back-to-login"
            >
                {{ $t('auth.login.page_title') }}
            </TextLink>
        </div>
    </AuthLayout>
</template>
