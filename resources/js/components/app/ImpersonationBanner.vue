<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { IconEye } from '@tabler/icons-vue';

import { Button } from '@/components/ui/button';
import { destroy as stopImpersonation } from '@/routes/admin/impersonation';
import type { SharedData } from '@/types';

const page = usePage<SharedData>();
</script>

<template>
    <div
        v-if="page.props.impersonating"
        class="flex shrink-0 flex-wrap items-center justify-center gap-x-3 gap-y-1.5 bg-foreground px-4 py-2 text-sm text-background"
        data-testid="impersonation-banner"
    >
        <span class="flex min-w-0 items-center gap-2">
            <IconEye class="size-4 shrink-0 opacity-70" />
            <span>{{
                $t('impersonation.banner', {
                    name: page.props.auth.user.name,
                    email: page.props.auth.user.email,
                })
            }}</span>
        </span>
        <Form v-bind="stopImpersonation.form()" #default="{ processing }">
            <Button
                type="submit"
                size="sm"
                variant="secondary"
                class="h-7 rounded-full px-3"
                data-testid="impersonation-stop"
                :loading="processing"
            >
                {{ $t('impersonation.stop') }}
            </Button>
        </Form>
    </div>
</template>
