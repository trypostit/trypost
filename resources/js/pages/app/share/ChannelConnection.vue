<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    IconArrowLeft,
    IconCircleCheck,
    IconClockHour4,
    IconLinkOff,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ChannelPlatformGrid from '@/components/app/channels/ChannelPlatformGrid.vue';
import InstagramConnectStep from '@/components/app/channels/InstagramConnectStep.vue';
import TelegramConnectStep from '@/components/app/channels/TelegramConnectStep.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Avatar } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import date from '@/date';
import ConnectLayout from '@/layouts/ConnectLayout.vue';
import { filled } from '@/lib/helpers';
import { connect } from '@/routes/share';
import { Platform } from '@/types/app/platform';
import type {
    ConnectedShareChannel,
    ShareLinkPageStatus,
} from '@/types/app/share-link';
import type { AvailablePlatform } from '@/types/app/social-account';

const props = withDefaults(
    defineProps<{
        status: ShareLinkPageStatus;
        token?: string;
        workspace?: string;
        expiresAt?: string;
        platforms?: AvailablePlatform[];
        connected?: ConnectedShareChannel[];
    }>(),
    {
        token: '',
        workspace: '',
        expiresAt: '',
        platforms: () => [],
        connected: () => [],
    },
);

type Step = 'networks' | 'instagram' | 'telegram';

const step = ref<Step>('networks');

const isActive = computed(() => props.status === 'active');
const hasConnected = computed(() => filled(props.connected));
const onlyPlatform = computed(() => {
    if (props.platforms.length !== 1) {
        return null;
    }

    return props.platforms[0];
});
const instagramMethods = computed((): string[] => {
    const instagram = props.platforms.find(
        (platform) => platform.value === Platform.Instagram,
    );

    const methods = instagram?.connect_methods;

    if (filled(methods)) {
        return methods;
    }

    return [];
});
const unavailableIcon = computed(() => {
    if (props.status === 'expired') {
        return IconClockHour4;
    }

    return IconLinkOff;
});

const expiresIn = (): string => date.diffForHumans(props.expiresAt);

const start = (platform: string): void => {
    router.visit(connect.url({ token: props.token, platform }));
};

const selectPlatform = (platform: string): void => {
    if (platform === Platform.Telegram) {
        step.value = 'telegram';
        return;
    }

    if (platform !== Platform.Instagram) {
        start(platform);
        return;
    }

    if (instagramMethods.value.length === 1) {
        start(instagramMethods.value[0]);
        return;
    }

    step.value = 'instagram';
};

const connectOnlyPlatform = (): void => {
    const platform = onlyPlatform.value;

    if (filled(platform)) {
        selectPlatform(platform.value);
    }
};

const backToNetworks = (): void => {
    step.value = 'networks';
};

const telegramConnected = (): void => {
    step.value = 'networks';
    router.reload({ only: ['connected'] });
};

const channelName = (channel: ConnectedShareChannel): string => {
    if (filled(channel.name)) {
        return channel.name;
    }

    if (filled(channel.username)) {
        return channel.username;
    }

    return '';
};
</script>

<template>
    <ConnectLayout :title="$t('share_links.page.title')" wide>
        <div
            v-if="!isActive"
            class="flex flex-col items-center gap-4 py-10 text-center"
            data-testid="share-unavailable"
            :data-status="status"
        >
            <span
                class="flex size-12 items-center justify-center rounded-full bg-muted"
            >
                <component
                    :is="unavailableIcon"
                    class="size-6 text-muted-foreground"
                />
            </span>
            <h1 class="text-xl leading-tight font-medium text-foreground">
                {{ $t(`share_links.page.states.${status}.title`) }}
            </h1>
            <p class="text-sm text-muted-foreground">
                {{ $t('share_links.page.states.ask_again') }}
            </p>
        </div>

        <template v-else-if="step !== 'networks'">
            <Button
                variant="ghost"
                size="sm"
                class="self-start"
                data-testid="share-back"
                @click="backToNetworks"
            >
                <IconArrowLeft class="size-4 rtl:rotate-180" />
                {{ $t('share_links.page.back') }}
            </Button>
            <InstagramConnectStep
                v-if="step === 'instagram'"
                standalone
                :methods="instagramMethods"
                @select="start"
            />
            <TelegramConnectStep
                v-else
                :share-token="token"
                @connected="telegramConnected"
            />
        </template>

        <template v-else>
            <div class="flex flex-col gap-2 text-center">
                <h1
                    class="text-xl leading-tight font-medium text-foreground"
                    data-testid="share-title"
                >
                    {{ $t('share_links.page.heading', { workspace }) }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ $t('share_links.page.description') }}
                </p>
                <p
                    class="text-sm text-muted-foreground"
                    data-testid="share-expiry"
                >
                    {{ $t('share_links.page.expires', { time: expiresIn() }) }}
                </p>
            </div>

            <section
                v-if="hasConnected"
                class="flex flex-col gap-2"
                data-testid="share-connected"
            >
                <h2 class="text-center text-sm font-medium text-foreground">
                    {{ $t('share_links.page.connected') }}
                </h2>
                <ul class="flex flex-col divide-y rounded-xl border">
                    <li
                        v-for="channel in connected"
                        :key="channel.id"
                        class="flex items-center gap-3 px-4 py-3"
                        :data-testid="`share-connected-${channel.id}`"
                    >
                        <div class="relative">
                            <Avatar
                                :src="channel.avatar"
                                :name="channelName(channel)"
                                class="size-9"
                            />
                            <PlatformLogo
                                :platform="channel.platform"
                                :size="16"
                                class="absolute -end-1 -bottom-1"
                            />
                        </div>
                        <span
                            class="min-w-0 flex-1 truncate text-sm text-foreground"
                        >
                            {{ channelName(channel) }}
                        </span>
                        <IconCircleCheck class="size-5 text-success" />
                    </li>
                </ul>
            </section>

            <Button
                v-if="onlyPlatform"
                size="lg"
                data-testid="share-connect-only"
                @click="connectOnlyPlatform"
            >
                <PlatformLogo :platform="onlyPlatform.value" :size="20" />
                {{
                    $t('share_links.page.connect_network', {
                        network: onlyPlatform.label,
                    })
                }}
            </Button>

            <section v-else class="flex flex-col gap-3">
                <h2 class="text-center text-sm font-medium text-foreground">
                    <template v-if="hasConnected">
                        {{ $t('share_links.page.connect_another') }}
                    </template>
                    <template v-else>
                        {{ $t('share_links.page.choose') }}
                    </template>
                </h2>
                <ChannelPlatformGrid
                    :platforms="platforms"
                    @select="selectPlatform"
                />
            </section>
        </template>
    </ConnectLayout>
</template>
