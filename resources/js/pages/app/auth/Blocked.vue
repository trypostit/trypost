<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
</script>

<template>
    <AuthLayout
        :title="$t('auth.blocked_title')"
        :description="$t('auth.blocked_help')"
    >
        <Head :title="$t('auth.blocked_title')" />

        <Button as-child class="w-full">
            <a
                href="mailto:support@trypost.it"
                data-testid="blocked-contact-support"
            >
                {{ $t('auth.blocked_contact') }}
            </a>
        </Button>
    </AuthLayout>
</template>
