<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { IconExternalLink } from '@tabler/icons-vue';
import { computed, type Component } from 'vue';

import SettingsSidebar from '@/components/app/settings/SettingsSidebar.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import AppSidebarLayout from '@/layouts/AppSidebarLayout.vue';
import WelcomeLayout from '@/layouts/WelcomeLayout.vue';
import { index as postsIndex } from '@/routes/app/posts';
import type { SharedData } from '@/types';

type Props = {
    fullWidth?: boolean;
    centered?: boolean;
    /** A page of columns (the channels list) gets more room than a form. */
    wide?: boolean;
    /** How many items the page lists, shown after the title: "Channels (12)". */
    total?: number | null;
    title?: string;
    description?: string;
    /** Docs page linked as "Learn more" at the end of the description. */
    learnMoreUrl?: string;
};

const props = withDefaults(defineProps<Props>(), {
    fullWidth: false,
    centered: false,
    wide: false,
    total: null,
    title: undefined,
    description: undefined,
    learnMoreUrl: undefined,
});

/** The page drops the sidebar layout's width cap when it asks for full width, centers its content or is wide. */
const layoutFullWidth = computed((): boolean => {
    if (props.fullWidth) {
        return true;
    }

    if (props.centered) {
        return true;
    }

    return props.wide;
});

const page = usePage<SharedData>();

type Shell = { layout: Component; props: Record<string, unknown> };

/** Without app access, the server sends the back link on to the Welcome screen that fits the user. */
const shell = computed((): Shell => {
    if (page.props.auth.hasAppAccess) {
        return {
            layout: AppSidebarLayout,
            props: { fullWidth: layoutFullWidth.value },
        };
    }

    return {
        layout: WelcomeLayout,
        props: { backUrl: postsIndex.url(), alignTop: true },
    };
});

/** A page of columns (the channels list) gets more room than a form. */
const pageWidth = computed((): string => {
    if (props.wide) {
        return 'max-w-[1120px]';
    }

    return 'max-w-[664px]';
});
</script>

<template>
    <component :is="shell.layout" v-bind="shell.props">
        <template #sidebar>
            <SettingsSidebar />
        </template>
        <template v-if="$slots['header']" #header>
            <slot name="header" />
        </template>
        <template v-if="$slots['header'] && $slots['header-actions']" #header-actions>
            <slot name="header-actions" />
        </template>

        <div
            v-if="centered"
            class="flex flex-1 flex-col items-center px-4 py-16"
            data-testid="settings-centered"
        >
            <div class="my-auto w-full max-w-[664px]">
                <slot />
            </div>
        </div>

        <div
            v-else-if="title"
            class="mx-auto flex w-full flex-col gap-8 px-4 pt-2 pb-16 md:px-8 md:pt-10"
            :class="pageWidth"
            data-testid="settings-page"
        >
            <header class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <HeaderTitle :title="title" :total="total" />
                    <p
                        v-if="description"
                        class="mt-1 text-sm text-muted-foreground"
                        data-testid="settings-page-description"
                    >
                        {{ description }}
                        <a
                            v-if="learnMoreUrl"
                            :href="learnMoreUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                            data-testid="settings-page-learn-more"
                        >
                            {{ $t('common.learn_more') }}
                            <IconExternalLink class="size-3.5" />
                        </a>
                    </p>
                </div>
                <div
                    v-if="$slots['actions']"
                    class="flex shrink-0 items-center gap-2"
                >
                    <slot name="actions" />
                </div>
            </header>

            <slot />
        </div>

        <slot v-else />
    </component>
</template>
