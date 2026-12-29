<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { IconCheck, IconSearch } from '@tabler/icons-vue';
import { computed, nextTick, ref } from 'vue';

import ChannelChargeDialog from '@/components/app/billing/ChannelChargeDialog.vue';
import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import WelcomeChoiceCard from '@/components/app/welcome/WelcomeChoiceCard.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import WelcomeLayout from '@/layouts/WelcomeLayout.vue';
import { blank, filled } from '@/lib/helpers';
import { filterBySearch } from '@/lib/search';
import { channelsReviewArt, welcomeOptionArt } from '@/lib/welcomeOptions';
import {
    cancel as cancelRoute,
    destroy as destroyRoute,
    move as moveRoute,
} from '@/routes/app/billing/channels/review';
import type { PendingChannelCharge } from '@/types/app/plan';
import type { Translate } from '@/types/translate';

type Choice = 'move' | 'remove' | 'cancel';

interface ReviewedChannel {
    id: string;
    platform: string;
    display_label: string | null;
    handle_label: string | null;
    avatar_url: string | null;
}

interface ReviewedWorkspace {
    id: string;
    name: string;
    channels: ReviewedChannel[];
}

const CHOICES: Choice[] = ['move', 'remove', 'cancel'];

const props = defineProps<{
    included: number;
    channelCount: number;
    canAct: boolean;
    ownerName: string;
    workspaces: ReviewedWorkspace[];
}>();

const page = usePage();

const choice = ref<Choice | null>(null);
const selected = ref<string[]>([]);
const search = ref('');
const pendingCharge = ref<PendingChannelCharge | null>(null);
const isRemoveDialogOpen = ref(false);
const isMoving = ref(false);
const isRemoving = ref(false);

const channelsError = computed(
    (): string | undefined => page.props.errors?.channels,
);

const neededToRemove = computed(
    (): number => props.channelCount - props.included,
);

const stillToRemove = computed(
    (): number => neededToRemove.value - selected.value.length,
);

const canRemove = computed((): boolean => stillToRemove.value <= 0);

const picksChannels = computed((): boolean => choice.value === 'remove');

const showsStillToRemove = computed((): boolean => {
    if (!picksChannels.value) {
        return false;
    }

    return !canRemove.value;
});

const choicesClass = computed((): string | undefined => {
    if (picksChannels.value) {
        return undefined;
    }

    return 'lg:col-span-2 lg:mx-auto lg:w-xl';
});

const descriptionKey = computed((): string => {
    if (props.canAct) {
        return 'billing.channels.review.description';
    }

    return 'billing.channels.review.member_description';
});

const showsActions = computed((): boolean => {
    if (!props.canAct) {
        return false;
    }

    return !picksChannels.value;
});

const layoutSize = computed((): '6xl' | 'xl' => {
    if (picksChannels.value) {
        return '6xl';
    }

    return 'xl';
});

const progressReplacements = computed(
    (): Record<string, string> => ({
        selected: String(selected.value.length),
        needed: String(neededToRemove.value),
    }),
);

const progressClass = computed((): string => {
    if (canRemove.value) {
        return 'bg-success-subtle text-success-text';
    }

    if (filled(selected.value)) {
        return 'bg-primary-subtle text-primary-text';
    }

    return 'bg-secondary text-foreground';
});

const visibleWorkspaces = computed((): ReviewedWorkspace[] =>
    props.workspaces
        .map((workspace) => ({
            ...workspace,
            channels: filterBySearch(workspace.channels, search.value, (channel) => [
                channel.display_label,
                channel.handle_label,
                getPlatformLabel(channel.platform),
                workspace.name,
            ]),
        }))
        .filter((workspace) => filled(workspace.channels)),
);

const hasVisibleChannels = computed((): boolean =>
    filled(visibleWorkspaces.value),
);

const continueDisabled = computed((): boolean => {
    if (blank(choice.value)) {
        return true;
    }

    if (choice.value === 'remove') {
        return !canRemove.value;
    }

    return false;
});

const replacements = computed(
    (): Record<string, string> => ({
        count: String(props.channelCount),
        included: String(props.included),
    }),
);

const memberReplacements = computed(
    (): Record<string, string> => ({ owner: props.ownerName }),
);

const stillToRemoveReplacements = computed(
    (): Record<string, string> => ({ count: String(stillToRemove.value) }),
);

const selectedReplacements = computed(
    (): Record<string, string> => ({ count: String(selected.value.length) }),
);

const choiceLabel = ($t: Translate, option: Choice): string =>
    $t(`billing.channels.review.${option}_heading`, replacements.value);

const choiceDescription = ($t: Translate, option: Choice): string =>
    $t(`billing.channels.review.${option}_body`, replacements.value);

const continueLabel = ($t: Translate): string => {
    if (filled(choice.value)) {
        return $t(`billing.channels.review.${choice.value}_button`);
    }

    return $t('welcome.continue');
};

const isSelected = (channel: ReviewedChannel): boolean =>
    selected.value.includes(channel.id);

const channelName = (channel: ReviewedChannel): string => {
    if (filled(channel.display_label)) {
        return channel.display_label;
    }

    if (filled(channel.handle_label)) {
        return channel.handle_label;
    }

    return '';
};

const channelDetail = (channel: ReviewedChannel): string => {
    const network = getPlatformLabel(channel.platform);

    if (!filled(channel.display_label)) {
        return network;
    }

    if (!filled(channel.handle_label)) {
        return network;
    }

    return `${network} · ${channel.handle_label}`;
};

const changesLayout = (option: Choice): boolean => {
    if (option === 'remove') {
        return !picksChannels.value;
    }

    return picksChannels.value;
};

const animatesLayout = (): boolean => {
    if (!('startViewTransition' in document)) {
        return false;
    }

    return !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
};

const isChosen = (option: Choice): boolean => {
    return choice.value === option;
};

const pick = (option: Choice): void => {
    if (!changesLayout(option)) {
        choice.value = option;

        return;
    }

    if (!animatesLayout()) {
        choice.value = option;

        return;
    }

    document.startViewTransition(async () => {
        choice.value = option;
        await nextTick();
    });
};

const channelRowClass = (channel: ReviewedChannel): string => {
    if (isSelected(channel)) {
        return 'bg-accent';
    }

    return 'hover:bg-muted';
};

const toggleChannel = (channel: ReviewedChannel): void => {
    if (isSelected(channel)) {
        selected.value = selected.value.filter((id) => id !== channel.id);

        return;
    }

    selected.value = [...selected.value, channel.id];
};

const openMove = (): void => {
    pendingCharge.value = { channels: props.channelCount };
};

const closeMove = (): void => {
    pendingCharge.value = null;
};

const confirmMove = (): void => {
    router.post(
        moveRoute.url(),
        {},
        {
            onStart: () => {
                isMoving.value = true;
            },
            onFinish: () => {
                isMoving.value = false;
                pendingCharge.value = null;
            },
        },
    );
};

const openRemove = (): void => {
    isRemoveDialogOpen.value = true;
};

const closeRemove = (): void => {
    isRemoveDialogOpen.value = false;
};

const confirmRemove = (): void => {
    router.delete(destroyRoute.url(), {
        data: { channels: selected.value },
        onStart: () => {
            isRemoving.value = true;
        },
        onSuccess: () => {
            selected.value = [];
        },
        onFinish: () => {
            isRemoving.value = false;
            isRemoveDialogOpen.value = false;
        },
    });
};

const cancelSubscription = (): void => {
    router.post(cancelRoute.url());
};

const proceed = (): void => {
    if (choice.value === 'move') {
        openMove();

        return;
    }

    if (choice.value === 'remove') {
        openRemove();

        return;
    }

    if (choice.value === 'cancel') {
        cancelSubscription();
    }
};
</script>

<template>
    <Head :title="$t('billing.channels.review.title')" />

    <WelcomeLayout
        :title="$t('billing.channels.review.title')"
        :description="$t(descriptionKey, replacements)"
        :size="layoutSize"
        actions-size="xl"
    >
        <p
            v-if="!canAct"
            class="text-center text-sm text-muted-foreground"
            data-testid="channels-review-member"
        >
            {{ $t('billing.channels.review.member_body', memberReplacements) }}
        </p>

        <div
            v-else
            class="grid items-start gap-6 lg:grid-cols-[30rem_minmax(0,1fr)] lg:grid-rows-[auto_1fr] lg:gap-x-8"
            data-testid="channels-review"
        >
            <div
                class="flex flex-col gap-2 [view-transition-name:channels-review-choices] lg:col-start-1 lg:row-start-1"
                :class="choicesClass"
            >
                <WelcomeChoiceCard
                    v-for="option in CHOICES"
                    :key="option"
                    :label="choiceLabel($t, option)"
                    :description="choiceDescription($t, option)"
                    :art="welcomeOptionArt(channelsReviewArt, option)"
                    :selected="isChosen(option)"
                    :testid="`channels-review-${option}`"
                    @select="pick(option)"
                />
            </div>

            <section
                v-if="picksChannels"
                class="flex flex-col overflow-hidden rounded-2xl border border-border bg-card [view-transition-name:channels-review-channels] lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:max-h-[calc(100svh-14rem)]"
                data-testid="channels-review-channels"
            >
                <header class="flex flex-col gap-3 px-4 pt-4 pb-3">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="text-sm font-medium text-foreground">
                            {{ $t('billing.channels.review.remove_pick') }}
                        </h2>
                        <span
                            class="inline-flex h-6 shrink-0 items-center gap-1 rounded-full px-2.5 text-xs font-medium tabular-nums transition-control"
                            :class="progressClass"
                            data-testid="channels-review-progress"
                        >
                            <IconCheck v-if="canRemove" class="size-3.5" />
                            {{
                                $t(
                                    'billing.channels.review.remove_progress',
                                    progressReplacements,
                                )
                            }}
                        </span>
                    </div>
                    <div class="relative">
                        <IconSearch
                            class="pointer-events-none absolute start-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            class="h-9 ps-8"
                            :placeholder="
                                $t('billing.channels.review.remove_search')
                            "
                            data-testid="channels-review-search"
                        />
                    </div>
                </header>

                <div
                    class="min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto overscroll-contain px-2 pb-2"
                >
                    <p
                        v-if="!hasVisibleChannels"
                        class="p-8 text-center text-sm text-muted-foreground"
                        data-testid="channels-review-empty"
                    >
                        {{ $t('billing.channels.review.remove_empty') }}
                    </p>
                    <div
                        v-for="workspace in visibleWorkspaces"
                        :key="workspace.id"
                    >
                        <h3
                            class="sticky top-0 z-10 flex items-center gap-2 bg-card px-2 pt-3 pb-1.5 text-xs font-medium text-muted-foreground"
                        >
                            <span class="truncate">{{ workspace.name }}</span>
                            <span
                                class="inline-flex h-4.5 min-w-4.5 shrink-0 items-center justify-center rounded-full bg-secondary px-1 text-xs font-medium text-foreground tabular-nums"
                                >{{ workspace.channels.length }}</span
                            >
                        </h3>
                        <ul class="flex flex-col gap-0.5">
                            <li
                                v-for="channel in workspace.channels"
                                :key="channel.id"
                            >
                                <label
                                    class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-2 transition-control"
                                    :class="channelRowClass(channel)"
                                    :data-testid="`channels-review-channel-${channel.id}`"
                                >
                                    <ChannelAvatar
                                        :platform="channel.platform"
                                        :name="channelName(channel)"
                                        :src="channel.avatar_url"
                                        :size="40"
                                        ring="card"
                                    />
                                    <span class="flex min-w-0 flex-1 flex-col">
                                        <span
                                            class="truncate text-sm font-emphasis text-foreground"
                                        >
                                            {{ channelName(channel) }}
                                        </span>
                                        <span
                                            class="truncate text-sm text-muted-foreground"
                                        >
                                            {{ channelDetail(channel) }}
                                        </span>
                                    </span>
                                    <Checkbox
                                        :model-value="isSelected(channel)"
                                        class="me-1"
                                        @update:model-value="
                                            toggleChannel(channel)
                                        "
                                    />
                                </label>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <div
                v-if="picksChannels"
                class="flex flex-col gap-3 max-lg:sticky max-lg:bottom-0 max-lg:-mx-4 max-lg:border-t max-lg:border-border max-lg:bg-muted max-lg:px-4 max-lg:py-3 lg:col-start-1 lg:row-start-2"
            >
                <p
                    v-if="channelsError"
                    class="text-sm text-destructive"
                    data-testid="channels-review-error"
                >
                    {{ channelsError }}
                </p>
                <p
                    v-if="showsStillToRemove"
                    class="text-sm text-muted-foreground"
                    data-testid="channels-review-still-to-remove"
                >
                    {{
                        $t(
                            'billing.channels.review.remove_needed',
                            stillToRemoveReplacements,
                        )
                    }}
                </p>
                <Button
                    size="lg"
                    class="w-full"
                    variant="destructive"
                    :disabled="continueDisabled"
                    data-testid="channels-review-continue"
                    @click="proceed"
                >
                    {{ continueLabel($t) }}
                </Button>
            </div>
        </div>

        <template v-if="showsActions" #actions>
            <div class="flex w-full flex-col items-center gap-3 sm:max-w-sm">
                <p
                    v-if="channelsError"
                    class="text-sm text-destructive"
                    data-testid="channels-review-error"
                >
                    {{ channelsError }}
                </p>
                <Button
                    size="lg"
                    class="w-full"
                    :disabled="continueDisabled"
                    :loading="isMoving"
                    data-testid="channels-review-continue"
                    @click="proceed"
                >
                    {{ continueLabel($t) }}
                </Button>
            </div>
        </template>

        <ChannelChargeDialog
            :charge="pendingCharge"
            :processing="isMoving"
            @confirm="confirmMove"
            @cancel="closeMove"
        />

        <Dialog v-model:open="isRemoveDialogOpen">
            <DialogContent data-testid="channels-review-remove-dialog">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            $tChoice(
                                'billing.channels.review.remove_confirm_title',
                                selected.length,
                                selectedReplacements,
                            )
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            $t(
                                'billing.channels.review.remove_confirm_description',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="outline"
                        data-testid="channels-review-remove-cancel"
                        @click="closeRemove"
                    >
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button
                        variant="destructive"
                        :loading="isRemoving"
                        data-testid="channels-review-remove-confirm"
                        @click="confirmRemove"
                    >
                        {{
                            $t('billing.channels.review.remove_confirm_button')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </WelcomeLayout>
</template>
