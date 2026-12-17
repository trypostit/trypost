<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';

import VerifiedBadge from '@/components/app/VerifiedBadge.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Avatar } from '@/components/ui/avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { VerifiedBadge as VerifiedBadgeType } from '@/types/app/social-account';
import { Platform } from '@/types/platform';
import { isConnectionLost, type SocialAccountStatusValue } from '@/types/social-account-status';

type ChannelAvatarSize = 20 | 24 | 28 | 32 | 40 | 44 | 64;

type ChannelAvatarRing = 'background' | 'card' | 'popover' | 'sidebar';

interface SizeSpec {
    avatar: string;
    fallback: string;
    badge: number;
    offset: string;
    reserve: string;
    dot: string;
    verified: string;
}

/**
 * The badge sits outside the avatar's bottom-end corner: it overhangs by about
 * a third of its size on the end side and a fifth at the bottom, and `reserve`
 * keeps that overhang clear of whatever follows the avatar.
 */
const SIZES: Record<ChannelAvatarSize, SizeSpec> = {
    20: {
        avatar: 'size-5 rounded-md',
        fallback: 'text-[8px]',
        badge: 10,
        offset: '-end-1 -bottom-0.5',
        reserve: 'me-0.5',
        dot: '-top-0.5 -start-0.5 size-1.5',
        verified: '-top-1 -end-1 size-2.5',
    },
    24: {
        avatar: 'size-6 rounded-md',
        fallback: 'text-[9px]',
        badge: 12,
        offset: '-end-1 -bottom-0.5',
        reserve: 'me-0.5',
        dot: '-top-0.5 -start-0.5 size-2',
        verified: '-top-1 -end-1 size-3',
    },
    28: {
        avatar: 'size-7 rounded-md',
        fallback: 'text-[10px]',
        badge: 18,
        offset: '-end-1.5 -bottom-1',
        reserve: 'me-1',
        dot: '-top-0.5 -start-0.5 size-2',
        verified: '-top-1 -end-1 size-3.5',
    },
    32: {
        avatar: 'size-8 rounded-lg',
        fallback: 'text-[10px]',
        badge: 18,
        offset: '-end-1.5 -bottom-1',
        reserve: 'me-1',
        dot: '-top-0.5 -start-0.5 size-2.5',
        verified: '-top-1 -end-1 size-4',
    },
    40: {
        avatar: 'size-10 rounded-xl',
        fallback: 'text-xs',
        badge: 22,
        offset: '-end-2 -bottom-1',
        reserve: 'me-1.5',
        dot: '-top-1 -start-1 size-2.5',
        verified: '-top-1 -end-1 size-4.5',
    },
    44: {
        avatar: 'size-11 rounded-xl',
        fallback: 'text-xs',
        badge: 24,
        offset: '-end-2 -bottom-1',
        reserve: 'me-1.5',
        dot: '-top-1 -start-1 size-3',
        verified: '-top-1 -end-1 size-5',
    },
    64: {
        avatar: 'size-16 rounded-2xl',
        fallback: 'text-sm',
        badge: 28,
        offset: '-end-2.5 -bottom-1.5',
        reserve: 'me-2',
        dot: '-top-1 -start-1 size-3.5',
        verified: '-top-1.5 -end-1.5 size-6',
    },
};

const props = withDefaults(
    defineProps<{
        platform: string;
        name: string;
        src?: string | null;
        size?: ChannelAvatarSize;
        ring?: ChannelAvatarRing;
        status?: SocialAccountStatusValue | null;
        accountId?: string | null;
        reserveSpace?: boolean;
        badge?: boolean;
        avatarClass?: HTMLAttributes['class'];
        verified?: VerifiedBadgeType | null;
        /** `square` keeps the system's rounded square; `round` makes a circle. */
        shape?: 'square' | 'round';
    }>(),
    {
        src: null,
        size: 32,
        ring: 'background',
        status: null,
        accountId: null,
        reserveSpace: true,
        badge: true,
        avatarClass: undefined,
        verified: null,
        shape: 'square',
    },
);

const spec = computed(() => SIZES[props.size]);

/**
 * YouTube's branding rules keep its logo whole, on a plain background and clear of anything
 * around it, so a YouTube channel shows the logo in place of its photo, never as a badge on it.
 */
const showsLogoInPlaceOfPhoto = computed((): boolean => {
    if (props.platform === Platform.YouTube) {
        return true;
    }

    return false;
});

const showsBadge = computed((): boolean => {
    if (showsLogoInPlaceOfPhoto.value) {
        return false;
    }

    return props.badge;
});

const reserveClass = computed((): string => {
    if (props.reserveSpace && showsBadge.value) {
        return spec.value.reserve;
    }

    return '';
});

const ringClasses: Record<ChannelAvatarRing, string> = {
    background: 'ring-background',
    card: 'ring-card',
    popover: 'ring-popover',
    sidebar: 'ring-sidebar',
};

const disconnected = computed(() => isConnectionLost(props.status));
</script>

<template>
    <span
        :class="['relative inline-flex shrink-0', reserveClass]"
    >
        <span
            v-if="showsLogoInPlaceOfPhoto"
            :class="['inline-flex items-center justify-center', spec.avatar]"
        >
            <PlatformLogo :platform="platform" :size="size" :title="null" />
        </span>
        <Avatar
            v-else
            :src="src"
            :name="name"
            :class="cn(spec.avatar, shape === 'round' && 'rounded-full', avatarClass)"
            :fallback-class="['bg-secondary font-bold', spec.fallback]"
        />
        <PlatformLogo
            v-if="showsBadge"
            :platform="platform"
            :size="spec.badge"
            :ring="ring"
            :title="null"
            :class="['absolute', spec.offset]"
            data-testid="channel-avatar-badge"
        />
        <VerifiedBadge
            v-if="verified"
            :badge="verified"
            :class="['absolute z-10 rounded-full bg-white', spec.verified]"
            :data-testid="
                accountId
                    ? `channel-avatar-verified-${accountId}`
                    : 'channel-avatar-verified'
            "
        />
        <TooltipProvider v-if="disconnected" :delay-duration="200">
            <Tooltip>
                <TooltipTrigger as-child>
                    <span
                        role="img"
                        :aria-label="$t('channels.connection_lost_hint')"
                        :class="[
                            'absolute z-10 rounded-full bg-destructive ring-2',
                            spec.dot,
                            ringClasses[ring],
                        ]"
                        :data-testid="
                            accountId
                                ? `channel-avatar-disconnected-${accountId}`
                                : 'channel-avatar-disconnected'
                        "
                    />
                </TooltipTrigger>
                <TooltipContent>
                    {{ $t('channels.connection_lost_hint') }}
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>
        <slot />
    </span>
</template>
