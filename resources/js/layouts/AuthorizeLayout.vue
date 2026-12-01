<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import AppLogo from '@/components/app/AppLogo.vue';
import ImpersonationBanner from '@/components/app/ImpersonationBanner.vue';
import { filled } from '@/lib/helpers';

defineProps<{
    title: string;
    description?: string;
    pageTitle?: string;
}>();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <Head v-if="pageTitle" :title="pageTitle" />
        <ImpersonationBanner />
        <div
            class="flex flex-1 flex-col items-center justify-center p-6 md:p-10"
        >
            <div class="w-full max-w-md space-y-8">
                <div class="flex flex-col items-center gap-4 text-center">
                    <AppLogo class="text-[36px]" />
                    <div class="space-y-2">
                        <h1
                            class="text-xl font-semibold tracking-tight text-foreground"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="filled(description)"
                            class="text-sm text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                </div>

                <div
                    class="space-y-6 rounded-xl border border-border bg-card p-6 shadow-sm"
                >
                    <slot />
                </div>
            </div>
        </div>
    </div>
</template>
