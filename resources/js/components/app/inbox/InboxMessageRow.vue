<script setup lang="ts">
import {
    IconCheck,
    IconExternalLink,
    IconEyeOff,
    IconLink,
    IconLoader,
    IconTrash,
} from '@tabler/icons-vue';
import { useResizeObserver } from '@vueuse/core';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxLinkedText from '@/components/app/inbox/InboxLinkedText.vue';
import InboxReviewReplyState from '@/components/app/inbox/InboxReviewReplyState.vue';
import InboxReviewStars from '@/components/app/inbox/InboxReviewStars.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import {
    inboxAuthorName,
    isOutbound as isOutboundMessage,
    isReviewMessage,
} from '@/lib/app/inbox/threads';
import { safeHref } from '@/lib/app/safeHref';
import { blank, filled, transform } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';
import {
    InboxDeliveryStatus,
    InboxOrigin,
    type InboxMessage,
    type InboxReviewMessage,
    type InboxReviewReplyState as InboxReviewReplyStateValue,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<{
    message: InboxMessage;
    platform: PlatformValue;
    connectsToNext?: boolean;
    canReply?: boolean;
    retrying?: boolean;
    retryError?: string;
    rating?: number | null;
    hidesActions?: boolean;
}>();

const emit = defineEmits<{
    retry: [message: InboxMessage];
    delete: [message: InboxMessage];
}>();

const bodyEl = useTemplateRef<HTMLElement>('bodyEl');
const isExpanded = ref(false);
const isClamped = ref(false);
const isLinkCopied = ref(false);

const { avatarSrc } = useAvatarFallback();

const COPIED_MS = 2000;
let copiedTimer: number | undefined;

const platformUrl = computed(() => safeHref(props.message.platform_url));

const isOutbound = computed(() => isOutboundMessage(props.message));
const isSending = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Sending,
);
const isFailed = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Failed,
);

const canRetry = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    return props.message.can_retry;
});

const canDelete = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    return props.message.can_delete;
});

const showsActions = computed((): boolean => {
    if (props.hidesActions) {
        return false;
    }

    if (filled(platformUrl.value)) {
        return true;
    }

    return canDelete.value;
});

const hasRating = computed(() => filled(props.rating));

const isAnonymousReviewer = computed((): boolean => {
    if (!hasRating.value) {
        return false;
    }

    if (filled(props.message.author.name)) {
        return false;
    }

    return blank(props.message.author.username);
});

const authorName = computed(() =>
    inboxAuthorName(props.message, props.platform),
);

const networkLabel = computed(() => getPlatformLabel(props.platform));

const messageTestId = computed((): string => {
    if (isOutbound.value) {
        return 'inbox-outbound-message';
    }

    return 'inbox-message';
});

const sentVia = computed((): string => {
    if (props.message.origin === InboxOrigin.TryPost) {
        return 'TryPost';
    }

    return networkLabel.value;
});

const reviewReply = computed((): InboxReviewMessage | null => {
    if (!isOutbound.value) {
        return null;
    }

    if (!isReviewMessage(props.message)) {
        return null;
    }

    return props.message;
});

const rejectionReason = computed((): string | null =>
    transform(reviewReply.value, (reply) => reply.rejection_reason),
);

const reviewReplyState = computed((): InboxReviewReplyStateValue | null =>
    transform(reviewReply.value, (reply) => reply.review_reply_state),
);

const copiedAttribute = computed((): string => String(isLinkCopied.value));

const bodyClass = computed(() => ({
    'mt-1.5': hasRating.value,
    'mt-0.5': !hasRating.value,
    'line-clamp-3': !isExpanded.value,
}));

const showsSeeMore = computed((): boolean => {
    if (isClamped.value) {
        return true;
    }

    return isExpanded.value;
});

const seeMoreKey = computed((): string => {
    if (isExpanded.value) {
        return 'inbox.message.see_less';
    }

    return 'inbox.message.see_more';
});

type Translate = (key: string, replacements?: Record<string, string>) => string;

const displayedAuthor = (translate: Translate): string => {
    if (isAnonymousReviewer.value) {
        return translate('inbox.review.anonymous');
    }

    return authorName.value;
};

const failureReason = (translate: Translate): string => {
    if (filled(props.retryError)) {
        return props.retryError;
    }

    if (filled(props.message.delivery_error)) {
        return props.message.delivery_error;
    }

    return translate('inbox.message.failed', { network: networkLabel.value });
};

const measureClamp = async (): Promise<void> => {
    await nextTick();

    const element = bodyEl.value;

    if (!filled(element)) {
        return;
    }

    if (isExpanded.value) {
        return;
    }

    isClamped.value = element.scrollHeight > element.clientHeight + 1;
};

onMounted(measureClamp);
watch(() => props.message.body, measureClamp);
useResizeObserver(bodyEl, measureClamp);

const toggleExpanded = (): void => {
    isExpanded.value = !isExpanded.value;
};

const copyLink = async (): Promise<void> => {
    const url = platformUrl.value;

    if (!filled(url)) {
        return;
    }

    isLinkCopied.value = await copyToClipboard(url, undefined, {
        showSuccessToast: false,
    });

    window.clearTimeout(copiedTimer);
    copiedTimer = window.setTimeout(() => {
        isLinkCopied.value = false;
    }, COPIED_MS);
};

onBeforeUnmount(() => window.clearTimeout(copiedTimer));

const retryReply = (): void => {
    emit('retry', props.message);
};

const deleteReply = (): void => {
    emit('delete', props.message);
};
</script>

<template>
    <div
        class="group/message relative flex min-w-0 gap-3"
        :class="{ 'opacity-60': isSending }"
        :data-testid="messageTestId"
        :data-status="message.delivery_status"
        :data-message-id="message.id"
    >
        <div
            class="relative flex shrink-0 flex-col items-center"
            data-testid="inbox-message-avatar"
        >
            <ChannelAvatar
                :platform="platform"
                :name="displayedAuthor($t)"
                :src="avatarSrc(message.author.avatar_url)"
                :size="28"
                :badge="!isOutbound"
                :reserve-space="false"
                ring="card"
            />
            <span
                v-if="connectsToNext"
                class="mt-1 w-px flex-1 bg-border-strong"
                aria-hidden="true"
            />
        </div>

        <div class="min-w-0 flex-1" :class="{ 'pb-4': connectsToNext }">
            <div
                class="flex min-h-7 min-w-0 items-center gap-1.5 max-md:flex-wrap"
            >
                <span
                    class="truncate text-sm font-emphasis text-foreground max-md:text-base max-md:leading-6"
                    data-testid="inbox-message-author"
                    >{{ displayedAuthor($t) }}</span
                >
                <InboxTooltip
                    v-if="message.platform_created_at"
                    :label="date.formatDateTime(message.platform_created_at)"
                >
                    <time
                        class="shrink-0 text-xs leading-4.5 text-muted-foreground"
                        :datetime="message.platform_created_at"
                        tabindex="0"
                        data-testid="inbox-message-time"
                        >{{
                            date.diffForHumans(message.platform_created_at)
                        }}</time
                    >
                </InboxTooltip>
                <span
                    v-if="isOutbound"
                    class="shrink-0 text-xs leading-4.5 text-muted-foreground"
                    data-testid="inbox-message-origin"
                    :data-origin="message.origin"
                    >·
                    {{ $t('inbox.message.sent_via', { via: sentVia }) }}</span
                >
                <InboxTooltip
                    v-if="message.hidden_at"
                    :label="
                        $t('inbox.message.hidden', { network: networkLabel })
                    "
                >
                    <span
                        class="inline-flex shrink-0 text-muted-foreground"
                        tabindex="0"
                        :aria-label="
                            $t('inbox.message.hidden', {
                                network: networkLabel,
                            })
                        "
                        data-testid="inbox-message-hidden"
                    >
                        <IconEyeOff class="size-3.5" />
                    </span>
                </InboxTooltip>
                <InboxReviewReplyState
                    v-if="reviewReplyState"
                    :state="reviewReplyState"
                />
                <IconLoader
                    v-if="isSending"
                    class="size-3.5 shrink-0 animate-spin text-muted-foreground"
                    :aria-label="$t('inbox.message.sending')"
                    data-testid="inbox-message-sending"
                />
                <span
                    v-if="showsActions"
                    class="ms-auto flex shrink-0 items-center gap-0.5 opacity-0 transition-opacity group-focus-within/message:opacity-100 group-hover/message:opacity-100 [@media(hover:none)]:opacity-100"
                    data-testid="inbox-message-actions"
                >
                    <InboxTooltip
                        v-if="platformUrl"
                        :label="$t('inbox.message.view.comment')"
                    >
                        <a
                            :href="platformUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex size-6 items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-accent hover:text-foreground"
                            :aria-label="$t('inbox.message.view.comment')"
                            data-testid="inbox-message-open"
                            @click.stop
                        >
                            <IconExternalLink class="size-4" />
                        </a>
                    </InboxTooltip>
                    <InboxTooltip
                        v-if="platformUrl"
                        :label="$t('inbox.message.copy_link')"
                    >
                        <button
                            type="button"
                            class="inline-flex size-6 items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-accent hover:text-foreground"
                            :aria-label="$t('inbox.message.copy_link')"
                            data-testid="inbox-message-copy-link"
                            :data-copied="copiedAttribute"
                            @click.stop="copyLink"
                        >
                            <IconCheck v-if="isLinkCopied" class="size-4" />
                            <IconLink v-else class="size-4" />
                        </button>
                    </InboxTooltip>
                    <InboxTooltip
                        v-if="canDelete"
                        :label="$t('inbox.message.delete')"
                    >
                        <button
                            type="button"
                            class="inline-flex size-6 items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-accent hover:text-destructive"
                            :aria-label="$t('inbox.message.delete')"
                            data-testid="inbox-message-delete"
                            @click.stop="deleteReply"
                        >
                            <IconTrash class="size-4" />
                        </button>
                    </InboxTooltip>
                </span>
            </div>

            <div v-if="rating" class="mt-1 flex h-3.5 items-center">
                <InboxReviewStars :rating="rating" />
            </div>

            <p
                v-if="message.body"
                ref="bodyEl"
                data-testid="inbox-message-body"
                class="text-sm wrap-anywhere whitespace-pre-line text-foreground max-md:text-base max-md:leading-6"
                :class="bodyClass"
            >
                <InboxLinkedText :text="message.body" />
            </p>
            <button
                v-if="showsSeeMore"
                type="button"
                class="mt-2 text-xs font-medium text-foreground hover:underline max-md:text-sm"
                data-testid="inbox-message-see-more"
                @click.stop="toggleExpanded"
            >
                {{ $t(seeMoreKey) }}
            </button>

            <p
                v-if="rejectionReason"
                class="mt-2 text-xs leading-4.5 text-destructive-text"
                data-testid="inbox-review-rejected-reason"
            >
                {{ rejectionReason }}
            </p>

            <div
                v-if="isFailed"
                class="mt-2 flex flex-wrap items-center gap-2 text-xs leading-4.5 text-destructive-text"
                data-testid="inbox-message-failed"
            >
                <span data-testid="inbox-message-failed-reason">{{
                    failureReason($t)
                }}</span>
                <Button
                    v-if="canRetry"
                    variant="outline"
                    size="sm"
                    :loading="retrying"
                    data-testid="inbox-message-retry"
                    @click.stop="retryReply"
                >
                    {{ $t('inbox.message.try_again') }}
                </Button>
            </div>
        </div>
    </div>
</template>
